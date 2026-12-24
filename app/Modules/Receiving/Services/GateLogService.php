<?php

namespace App\Modules\Receiving\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\AttachmentServiceContract;
use App\Modules\Core\Contracts\DocumentNumberContract;
use App\Modules\Core\Services\WorkflowNotificationService;
use App\Modules\Empties\Contracts\EmptiesLedgerServiceContract;
use App\Modules\Empties\Models\EmptiesLedgerEntry;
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
            $poId = isset($data['po_id']) && is_numeric($data['po_id']) ? (int) $data['po_id'] : null;

            $loadNumber = isset($data['load_number']) && trim((string) $data['load_number']) !== ''
                ? trim((string) $data['load_number'])
                : null;

            if ($loadNumber === null && $poId !== null) {
                $poLoad = DB::table('purchase_orders')->where('id', $poId)->value('load_number');
                if (is_string($poLoad) && trim($poLoad) !== '') {
                    $loadNumber = trim($poLoad);
                }
            }

            /** @var GateLog $gateLog */
            $gateLog = GateLog::withoutGlobalScopes()->create([
                'branch_id' => $branchId,
                'gate_log_no' => $gateLogNo,
                'arrived_at' => $arrivedAt,
                'truck_plate' => $truckPlate,
                'driver_name' => $driverName,
                'driver_id_number' => $driverIdNumber,
                'load_number' => $loadNumber,
                'seal_number' => isset($data['seal_number']) && trim((string) $data['seal_number']) !== '' ? trim((string) $data['seal_number']) : null,
                'documents_received' => $documents,
                'po_id' => $poId,
                'status' => GateLog::STATUS_ARRIVED,
                'security_user_id' => $securityOfficer->id,
                'client_uuid' => $clientUuid,
                'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            ]);

            $this->notifyArrival($gateLog, $securityOfficer);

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

        $createdBatches = $this->ensureBatchesForReleasedGateLog($gateLog);
        $this->recordBottlerEmptiesForReleasedGateLog($gateLog, $user);
        $this->notifyOffloadingFinished($gateLog, $createdBatches, $user);

        return $gateLog->refresh();
    }

    /**
     * Automatically record bottler returnables received (+) from returnable PO products
     * and empties sent back (-) from purchase_order_empties when offloading finishes.
     */
    private function recordBottlerEmptiesForReleasedGateLog(GateLog $gateLog, User $user): void
    {
        if ($gateLog->po_id === null || ! app()->bound(EmptiesLedgerServiceContract::class)) {
            return;
        }

        // Guard against double-recording if already recorded for this gate log or its GRN
        $alreadyRecorded = DB::table('empties_ledger')
            ->where('document_type', 'gate_log')
            ->where('document_id', $gateLog->id)
            ->exists();

        if ($alreadyRecorded) {
            return;
        }

        $grnIds = DB::table('goods_receipts')->where('gate_log_id', $gateLog->id)->pluck('id')->all();
        if ($grnIds !== [] && DB::table('empties_ledger')->where('document_type', 'goods_receipt')->whereIn('document_id', $grnIds)->exists()) {
            return;
        }

        $supplierId = DB::table('purchase_orders')->where('id', $gateLog->po_id)->value('supplier_id');
        if (! is_numeric($supplierId)) {
            return;
        }
        $supplierId = (int) $supplierId;

        $ledger = app(EmptiesLedgerServiceContract::class);
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        // 1. Returnable full-goods received on the PO (+)
        $poLines = DB::table('purchase_order_lines')
            ->join('products', 'products.id', '=', 'purchase_order_lines.product_id')
            ->where('purchase_order_lines.purchase_order_id', $gateLog->po_id)
            ->where('products.is_returnable', true)
            ->get(['purchase_order_lines.product_id', 'purchase_order_lines.qty_cases']);

        foreach ($poLines as $line) {
            $qtyCases = (int) $line->qty_cases;
            if ($qtyCases <= 0) {
                continue;
            }

            $links = DB::table('returnable_links')
                ->where('product_id', (int) $line->product_id)
                ->get(['returnable_item_id', 'qty_per_case', 'empty_case_product_id']);

            if ($links->isEmpty()) {
                continue;
            }

            $emptyCaseProductId = $links->pluck('empty_case_product_id')->filter()->first();
            if (is_numeric($emptyCaseProductId)) {
                $ledger->recordEmptyCaseSkuMovement(
                    branchId: $gateLog->branch_id,
                    partyType: EmptiesLedgerEntry::PARTY_BOTTLER,
                    partyId: $supplierId,
                    productId: (int) $emptyCaseProductId,
                    casesDelta: $qtyCases,
                    condition: EmptiesLedgerEntry::CONDITION_GOOD,
                    documentType: 'gate_log',
                    documentId: $gateLog->id,
                    documentNo: $gateLog->gate_log_no,
                    user: $user,
                    postedAt: $now,
                    notes: 'Returnables received with bottler delivery',
                );
            } else {
                foreach ($links as $link) {
                    $delta = $qtyCases * max(1, (int) $link->qty_per_case);
                    $ledger->recordComponentMovement(
                        branchId: $gateLog->branch_id,
                        partyType: EmptiesLedgerEntry::PARTY_BOTTLER,
                        partyId: $supplierId,
                        returnableItemId: (int) $link->returnable_item_id,
                        qtyDelta: $delta,
                        condition: EmptiesLedgerEntry::CONDITION_GOOD,
                        documentType: 'gate_log',
                        documentId: $gateLog->id,
                        documentNo: $gateLog->gate_log_no,
                        user: $user,
                        postedAt: $now,
                        notes: 'Returnables received with bottler delivery',
                    );
                }
            }
        }

        // 2. Empties returned to supplier on the PO (-)
        $poEmpties = DB::table('purchase_order_empties')
            ->where('purchase_order_id', $gateLog->po_id)
            ->get(['empty_case_product_id', 'returnable_item_id', 'qty']);

        foreach ($poEmpties as $emp) {
            $qty = (int) $emp->qty;
            if ($qty <= 0) {
                continue;
            }

            if (is_numeric($emp->empty_case_product_id)) {
                $ledger->recordEmptyCaseSkuMovement(
                    branchId: $gateLog->branch_id,
                    partyType: EmptiesLedgerEntry::PARTY_BOTTLER,
                    partyId: $supplierId,
                    productId: (int) $emp->empty_case_product_id,
                    casesDelta: -$qty,
                    condition: EmptiesLedgerEntry::CONDITION_GOOD,
                    documentType: 'gate_log',
                    documentId: $gateLog->id,
                    documentNo: $gateLog->gate_log_no,
                    user: $user,
                    postedAt: $now,
                    notes: 'Empties returned to supplier on PO',
                );
            } elseif (is_numeric($emp->returnable_item_id)) {
                $ledger->recordComponentMovement(
                    branchId: $gateLog->branch_id,
                    partyType: EmptiesLedgerEntry::PARTY_BOTTLER,
                    partyId: $supplierId,
                    returnableItemId: (int) $emp->returnable_item_id,
                    qtyDelta: -$qty,
                    condition: EmptiesLedgerEntry::CONDITION_GOOD,
                    documentType: 'gate_log',
                    documentId: $gateLog->id,
                    documentNo: $gateLog->gate_log_no,
                    user: $user,
                    postedAt: $now,
                    notes: 'Empties returned to supplier on PO',
                );
            }
        }
    }

    /**
     * Automatically register batches with the load number when offloading finishes,
     * so warehouse staff do not have to manually re-enter load batches.
     */
    private function ensureBatchesForReleasedGateLog(GateLog $gateLog): int
    {
        $loadNumber = $this->resolveLoadNumber($gateLog);
        $productIds = $this->resolveProductIdsForGateLog($gateLog);

        if ($productIds === []) {
            return 0;
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $prodDate = $now->toDateString();
        $expiryDate = $now->addDays(180)->toDateString();
        $created = 0;

        foreach ($productIds as $productId) {
            $exists = DB::table('batches')
                ->where('product_id', $productId)
                ->where('batch_code', $loadNumber)
                ->exists();

            if (! $exists) {
                DB::table('batches')->insert([
                    'product_id' => $productId,
                    'batch_code' => $loadNumber,
                    'production_date' => $prodDate,
                    'expiry_date' => $expiryDate,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $created++;
            }
        }

        return $created;
    }

    private function resolveLoadNumber(GateLog $gateLog): string
    {
        if (is_string($gateLog->load_number) && trim($gateLog->load_number) !== '') {
            return trim($gateLog->load_number);
        }

        if ($gateLog->po_id !== null) {
            $poLoad = DB::table('purchase_orders')->where('id', $gateLog->po_id)->value('load_number');
            if (is_string($poLoad) && trim($poLoad) !== '') {
                return trim($poLoad);
            }
        }

        return $gateLog->gate_log_no;
    }

    /**
     * @return list<int>
     */
    private function resolveProductIdsForGateLog(GateLog $gateLog): array
    {
        $productIds = [];

        $grnIds = DB::table('goods_receipts')
            ->where('gate_log_id', $gateLog->id)
            ->pluck('id')
            ->all();

        if ($grnIds !== []) {
            foreach (DB::table('goods_receipt_lines')->whereIn('goods_receipt_id', $grnIds)->pluck('product_id')->all() as $pid) {
                $productIds[] = (int) $pid;
            }
        }

        if ($gateLog->po_id !== null) {
            foreach (DB::table('purchase_order_lines')->where('purchase_order_id', $gateLog->po_id)->pluck('product_id')->all() as $pid) {
                $productIds[] = (int) $pid;
            }
        }

        return array_values(array_unique($productIds));
    }

    private function notifyArrival(GateLog $gateLog, User $securityOfficer): void
    {
        $loadLabel = $gateLog->load_number ? " (Load {$gateLog->load_number})" : '';
        $invoiceUrl = $this->supplierInvoiceCreateUrl($gateLog);

        app(WorkflowNotificationService::class)->notifyRoles(
            branchId: $gateLog->branch_id,
            roleNames: WorkflowNotificationService::FINANCE_AND_ADMIN_ROLES,
            title: "Truck Arrived: {$gateLog->gate_log_no}{$loadLabel}",
            body: "Truck {$gateLog->truck_plate} (Driver: {$gateLog->driver_name}) arrived at the gate. Continue to register the Supplier Invoice — PO details will be pre-filled.",
            actionLabel: 'Continue to Supplier Invoice',
            actionUrl: $invoiceUrl,
            excludeUserId: $securityOfficer->id,
            color: 'info',
        );
    }

    private function notifyOffloadingFinished(GateLog $gateLog, int $createdBatches, User $actor): void
    {
        $loadNumber = $this->resolveLoadNumber($gateLog);
        $batchMsg = $createdBatches > 0
            ? " {$createdBatches} batch(es) were automatically added under Load Number {$loadNumber}."
            : " Load Number {$loadNumber} is ready in warehouse batches.";

        app(WorkflowNotificationService::class)->notifyRoles(
            branchId: $gateLog->branch_id,
            roleNames: WorkflowNotificationService::FINANCE_AND_ADMIN_ROLES,
            title: "Offloading Finished: {$gateLog->gate_log_no}",
            body: "Truck {$gateLog->truck_plate} finished offloading.{$batchMsg} Continue to complete the Supplier Invoice.",
            actionLabel: 'Continue to Supplier Invoice',
            actionUrl: $this->supplierInvoiceCreateUrl($gateLog),
            excludeUserId: $actor->id,
            color: 'success',
        );
    }

    private function supplierInvoiceCreateUrl(GateLog $gateLog): string
    {
        $query = ['gate_log_id' => $gateLog->id];
        if ($gateLog->po_id !== null) {
            $query['po_id'] = $gateLog->po_id;
        }

        return url('/admin/supplier-invoices/create').'?'.http_build_query($query);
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
