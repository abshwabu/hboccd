<?php

namespace App\Modules\Receiving\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\AttachmentServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Modules\Receiving\Models\GateLog;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GateLogService implements GateLogServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly DocumentNumberContract $numbers,
        private readonly ChecklistServiceContract $checklists,
        private readonly AttachmentServiceContract $attachments,
    ) {}

    public function recordArrival(array $data, User $securityOfficer): GateLog
    {
        $branchId = $data['branch_id'];

        if (! $this->access->can($securityOfficer, 'receiving.gate_logs.create', $branchId)) {
            throw new AuthorizationException('You do not have permission to record gate arrivals.');
        }

        $clientUuid = isset($data['client_uuid']) && trim((string) $data['client_uuid']) !== ''
            ? trim((string) $data['client_uuid'])
            : null;

        if ($clientUuid !== null) {
            /** @var GateLog|null $existing */
            $existing = GateLog::withoutGlobalScopes()
                ->where('client_uuid', $clientUuid)
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        $truckPlate = strtoupper(trim($data['truck_plate']));
        $driverName = trim($data['driver_name']);
        $driverIdNumber = trim($data['driver_id_number']);

        if ($truckPlate === '' || $driverName === '' || $driverIdNumber === '') {
            throw new InvalidArgumentException('Truck plate, driver name, and driver ID number are required.');
        }

        $documents = $this->normalizeDocuments($data['documents_received'] ?? []);
        $arrivedAt = isset($data['arrived_at']) && trim((string) $data['arrived_at']) !== ''
            ? CarbonImmutable::parse((string) $data['arrived_at'], 'Africa/Addis_Ababa')
            : CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use (
            $branchId,
            $arrivedAt,
            $truckPlate,
            $driverName,
            $driverIdNumber,
            $data,
            $documents,
            $securityOfficer,
            $clientUuid,
        ): GateLog {
            $gateLogNo = $this->numbers->next('gate_log', $branchId);

            /** @var GateLog $gateLog */
            $gateLog = GateLog::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'gate_log_no' => $gateLogNo,
                'arrived_at' => $arrivedAt,
                'truck_plate' => $truckPlate,
                'driver_name' => $driverName,
                'driver_id_number' => $driverIdNumber,
                'load_number' => isset($data['load_number']) && trim((string) $data['load_number']) !== '' ? trim((string) $data['load_number']) : null,
                'seal_number' => isset($data['seal_number']) && trim((string) $data['seal_number']) !== '' ? trim((string) $data['seal_number']) : null,
                'documents_received' => $documents,
                'po_id' => $data['po_id'] ?? null,
                'status' => GateLog::STATUS_ARRIVED,
                'security_user_id' => $securityOfficer->id,
                'client_uuid' => $clientUuid,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            ]);

            return $gateLog;
        });
    }

    public function admit(GateLog $gateLog, ?array $documentsReceived, User $user): GateLog
    {
        if (! $this->access->can($user, 'receiving.gate_logs.edit', $gateLog->branch_id)
            && ! $this->access->can($user, 'receiving.gate_logs.create', $gateLog->branch_id)) {
            throw new AuthorizationException('You do not have permission to admit trucks at the gate.');
        }

        if ($gateLog->status !== GateLog::STATUS_ARRIVED) {
            throw new DomainException("Only arrived trucks can be admitted (current status: {$gateLog->status}).");
        }

        if ($documentsReceived !== null) {
            $gateLog->documents_received = $this->normalizeDocuments(array_merge(
                $gateLog->documents_received,
                $documentsReceived,
            ));
        }

        if (! $gateLog->hasRequiredDocuments()) {
            $missing = implode(', ', $gateLog->missingRequiredDocuments());

            throw new DomainException("Truck cannot be admitted until required documents are flagged: {$missing}.");
        }

        $gateLog->forceFill([
            'documents_received' => $gateLog->documents_received,
            'status' => GateLog::STATUS_ADMITTED,
            'admitted_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $gateLog->refresh();
    }

    public function startOffloading(GateLog $gateLog, User $user): GateLog
    {
        if (! $this->access->can($user, 'receiving.gate_logs.edit', $gateLog->branch_id)
            && ! $this->access->can($user, 'receiving.goods_receipts.create', $gateLog->branch_id)) {
            throw new AuthorizationException('You do not have permission to start offloading.');
        }

        if ($gateLog->status !== GateLog::STATUS_ADMITTED) {
            throw new DomainException("Truck must be admitted before offloading can begin (current status: {$gateLog->status}).");
        }

        // Enforce Task 1 Gate Pre-Offload Checklist before offloading starts
        $this->checklists->assertComplete(ChecklistTemplate::CODE_GATE_PRE_OFFLOAD, $gateLog);

        $gateLog->forceFill([
            'status' => GateLog::STATUS_OFFLOADING,
            'offloading_started_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $gateLog->refresh();
    }

    public function release(GateLog $gateLog, User $user): GateLog
    {
        if (! $this->access->can($user, 'receiving.gate_logs.edit', $gateLog->branch_id)
            && ! $this->access->can($user, 'receiving.gate_logs.create', $gateLog->branch_id)) {
            throw new AuthorizationException('You do not have permission to release trucks at the gate.');
        }

        if (! in_array($gateLog->status, [GateLog::STATUS_ADMITTED, GateLog::STATUS_OFFLOADING], true)) {
            throw new DomainException("Only admitted or offloading trucks can be released (current status: {$gateLog->status}).");
        }

        $gateLog->forceFill([
            'status' => GateLog::STATUS_RELEASED,
            'released_at' => CarbonImmutable::now('Africa/Addis_Ababa'),
        ])->save();

        return $gateLog->refresh();
    }

    public function attachPhoto(GateLog $gateLog, string $photoType, UploadedFile $file, User $user): int
    {
        if (! $this->access->can($user, 'receiving.gate_logs.create', $gateLog->branch_id)
            && ! $this->access->can($user, 'receiving.gate_logs.edit', $gateLog->branch_id)) {
            throw new AuthorizationException('You do not have permission to attach gate photos.');
        }

        $allowed = ['document', 'seal'];
        if (! in_array($photoType, $allowed, true)) {
            throw new InvalidArgumentException("Invalid gate photo type [{$photoType}]. Allowed: document, seal.");
        }

        $attachment = $this->attachments->store(
            file: $file,
            attachableType: $gateLog->getMorphClass(),
            attachableId: $gateLog->id,
            branchId: $gateLog->branch_id,
            uploader: $user,
        );

        return (int) $attachment->getKey();
    }

    /**
     * @param  array<string, mixed>  $documents
     * @return array<string, bool>
     */
    private function normalizeDocuments(array $documents): array
    {
        $normalized = [
            'delivery_note' => (bool) ($documents['delivery_note'] ?? false),
            'bottler_invoice' => (bool) ($documents['bottler_invoice'] ?? false),
            'waybill' => (bool) ($documents['waybill'] ?? false),
        ];

        foreach ($documents as $key => $value) {
            if (! array_key_exists($key, $normalized)) {
                $normalized[(string) $key] = (bool) $value;
            }
        }

        return $normalized;
    }
}
