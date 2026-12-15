<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\NotificationServiceContract;
use App\Modules\Sales\Contracts\DispatchGateway;
use App\Modules\Sales\DTOs\GatePassDTO;
use App\Modules\Sales\Events\SaleReleased;
use App\Modules\Warehouse\Contracts\DispatchSheetServiceContract;
use App\Modules\Warehouse\Contracts\VehicleInspectionGate;
use App\Modules\Warehouse\Models\DispatchSheet;
use App\Modules\Warehouse\Models\PickList;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Real Module 10 implementation of Sales\Contracts\DispatchGateway.
 * Controls gate passes, pre-trip inspection gate, security match verification,
 * reservation-to-issue stock release, and SaleReleased / VanLoadReleased dispatch.
 */
class RealDispatchGateway implements DispatchGateway
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly NotificationServiceContract $notifications,
        private readonly VehicleInspectionGate $inspectionGate,
        private readonly DispatchSheetServiceContract $dispatchSheets,
    ) {}

    public function issueGatePass(
        int $branchId,
        int $dispatchSheetId,
        User $issuer,
        ?int $salesOrderId = null,
        ?int $salesInvoiceId = null,
    ): GatePassDTO {
        /** @var DispatchSheet $sheet */
        $sheet = DispatchSheet::withoutGlobalScopes()->with('pickList')->findOrFail($dispatchSheetId);
        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        $branchCode = (string) (DB::table('branches')->where('id', $branchId)->value('code') ?? 'BR');
        $seq = DB::table('gate_passes')->where('branch_id', $branchId)->count() + 1;
        $passNo = sprintf('GP-%s-%s-%06d', $branchCode, $now->format('Y'), $seq);
        $qrToken = 'GPQR-'.strtoupper(Str::random(16));

        $resolvedOrderId = $salesOrderId ?? ($sheet->pickList?->source_type === PickList::SOURCE_SALES_ORDER ? $sheet->pickList->source_id : null);
        $resolvedInvoiceId = $salesInvoiceId;
        if ($resolvedInvoiceId === null && $resolvedOrderId !== null) {
            $invId = DB::table('sales_invoices')->where('order_id', $resolvedOrderId)->orderByDesc('id')->value('id');
            $resolvedInvoiceId = $invId !== null ? (int) $invId : null;
        }

        $loadSummary = [
            'sheet_no' => $sheet->sheet_no,
            'dispatch_type' => $sheet->dispatch_type,
            'seal_no' => $sheet->seal_no,
            'full_goods_lines' => $sheet->opening_full_goods ?? [],
            'empties_issued' => $sheet->empties_issued ?? [],
        ];

        $id = (int) DB::table('gate_passes')->insertGetId([
            'branch_id' => $branchId,
            'pass_no' => $passNo,
            'qr_token' => $qrToken,
            'sales_order_id' => $resolvedOrderId,
            'sales_invoice_id' => $resolvedInvoiceId,
            'dispatch_sheet_id' => $sheet->id,
            'vehicle_plate' => $sheet->vehicle_id,
            'driver' => $sheet->driver_or_salesman,
            'load_summary' => json_encode($loadSummary, JSON_THROW_ON_ERROR),
            'status' => 'issued',
            'issued_by' => $issuer->id,
            'issued_at' => $now->toDateTimeString(),
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ]);

        return $this->hydrateDto($id);
    }

    public function findGatePass(string $passNoOrQr): GatePassDTO
    {
        $row = DB::table('gate_passes')
            ->where('pass_no', $passNoOrQr)
            ->orWhere('qr_token', $passNoOrQr)
            ->first();

        if ($row === null) {
            throw new DomainException("Gate pass [{$passNoOrQr}] not found.");
        }

        return $this->mapRowToDto($row);
    }

    public function gateOut(string $passNoOrQr, array $verification, User $securityOfficer): GatePassDTO
    {
        $pass = $this->findGatePass($passNoOrQr);

        $canGateOut = $this->access->can($securityOfficer, 'receiving.gate_logs.create', $pass->branchId)
            || $this->access->can($securityOfficer, 'warehouse.stock.approve', $pass->branchId);

        if (! $canGateOut) {
            throw new AuthorizationException('Only a Security Officer or authorized manager may perform gate-out.');
        }

        if ($pass->status === 'exited') {
            return $pass;
        }

        if ($pass->dispatchSheetId === null) {
            throw new DomainException("Gate pass {$pass->passNo} has no linked dispatch sheet.");
        }

        // 1. Pre-trip inspection gate (failed inspection blocks gate-out!)
        $this->inspectionGate->assertPassed($pass->dispatchSheetId);

        // 2. Match vehicle, driver, and load against documents; ANY difference blocks release & raises alert
        $mismatches = [];
        if (strcasecmp(trim($verification['vehicle_plate']), trim($pass->vehiclePlate)) !== 0) {
            $mismatches[] = "Vehicle plate mismatch (expected {$pass->vehiclePlate}, saw {$verification['vehicle_plate']})";
        }
        if (strcasecmp(trim($verification['driver']), trim($pass->driver)) !== 0) {
            $mismatches[] = "Driver mismatch (expected {$pass->driver}, saw {$verification['driver']})";
        }
        if (! $verification['load_matched']) {
            $mismatches[] = 'Physical load does not match dispatch sheet / gate pass documents'.(
                ! empty($verification['mismatch_notes']) ? ': '.$verification['mismatch_notes'] : ''
            );
        }

        if ($mismatches !== []) {
            $this->raiseGateMismatchAlert($pass, $mismatches, $securityOfficer);
            throw new DomainException('Gate-out blocked due to security discrepancy: '.implode('; ', $mismatches));
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($pass, $verification, $securityOfficer, $now): GatePassDTO {
            /** @var DispatchSheet $sheet */
            $sheet = DispatchSheet::withoutGlobalScopes()->with('pickList')->findOrFail($pass->dispatchSheetId);

            // Issue reserved stock & dispatch VanLoadReleased (if van_load) via DispatchSheetService
            if ($sheet->status !== DispatchSheet::STATUS_DISPATCHED) {
                $consumeReservations = $sheet->dispatch_type === DispatchSheet::TYPE_DEPOT_PICKUP
                    || $sheet->dispatch_type === DispatchSheet::TYPE_DELIVERY;

                $this->dispatchSheets->dispatch($sheet, $securityOfficer, consumeReservations: $consumeReservations);
            }

            // Record gate-out details
            DB::table('gate_passes')->where('id', $pass->id)->update([
                'status' => 'exited',
                'released_at' => $now->toDateTimeString(),
                'exited_at' => $now->toDateTimeString(),
                'exited_by' => $securityOfficer->id,
                'security_user_id' => $securityOfficer->id,
                'odometer_out' => (int) $verification['odometer_out'],
                'updated_at' => $now->toDateTimeString(),
            ]);

            // For depot sales orders: mark order released and dispatch SaleReleased
            if ($pass->salesOrderId !== null) {
                $orderNo = (string) (DB::table('sales_orders')->where('id', $pass->salesOrderId)->value('order_no') ?? '');
                $customerId = DB::table('sales_orders')->where('id', $pass->salesOrderId)->value('customer_id');

                DB::table('sales_orders')->where('id', $pass->salesOrderId)->update([
                    'status' => 'released',
                    'updated_at' => $now->toDateTimeString(),
                ]);

                SaleReleased::dispatch(
                    $pass->branchId,
                    $pass->salesOrderId,
                    $orderNo,
                    $pass->salesInvoiceId ?? 0,
                    $pass->id,
                    $pass->passNo,
                    $customerId !== null ? (int) $customerId : null,
                    $securityOfficer->id,
                );
            }

            return $this->hydrateDto($pass->id);
        });
    }

    public function recordGateReturn(string $passNoOrQr, int $odometerIn, User $securityOfficer): GatePassDTO
    {
        $pass = $this->findGatePass($passNoOrQr);
        if ($pass->odometerOut !== null && $odometerIn < $pass->odometerOut) {
            throw new DomainException("Return odometer ({$odometerIn}) cannot be less than departure odometer ({$pass->odometerOut}).");
        }

        DB::table('gate_passes')->where('id', $pass->id)->update([
            'odometer_in' => $odometerIn,
            'updated_at' => CarbonImmutable::now('Africa/Addis_Ababa')->toDateTimeString(),
        ]);

        return $this->hydrateDto($pass->id);
    }

    /**
     * @param  list<string>  $mismatches
     */
    private function raiseGateMismatchAlert(GatePassDTO $pass, array $mismatches, User $securityOfficer): void
    {
        $roleIds = DB::table('roles')
            ->whereIn('name', ['Operations Manager', 'Warehouse Manager/Supervisor', 'Owner/General Manager'])
            ->pluck('id')
            ->all();

        $userIds = DB::table('role_assignments')
            ->whereIn('role_id', $roleIds)
            ->where(static function ($q) use ($pass): void {
                $q->where('branch_id', $pass->branchId)->orWhereNull('branch_id');
            })
            ->pluck('user_id')
            ->unique()
            ->all();

        $recipients = User::query()->whereIn('id', $userIds)->get();
        if ($recipients->isNotEmpty()) {
            $this->notifications->notify(
                recipients: $recipients,
                title: "SECURITY ALERT: Gate-out mismatch on {$pass->passNo}",
                body: "Security officer {$securityOfficer->name} blocked gate-out: ".implode('; ', $mismatches),
                meta: ['gate_pass_id' => $pass->id, 'pass_no' => $pass->passNo, 'mismatches' => $mismatches],
            );
        }
    }

    private function hydrateDto(int $id): GatePassDTO
    {
        $row = DB::table('gate_passes')->where('id', $id)->first();
        if ($row === null) {
            throw new DomainException("Gate pass #{$id} not found.");
        }

        return $this->mapRowToDto($row);
    }

    private function mapRowToDto(object $row): GatePassDTO
    {
        $summary = is_string($row->load_summary ?? null)
            ? (json_decode($row->load_summary, true) ?: [])
            : [];

        return new GatePassDTO(
            id: (int) $row->id,
            branchId: (int) $row->branch_id,
            passNo: (string) $row->pass_no,
            qrToken: (string) ($row->qr_token ?? $row->pass_no),
            dispatchSheetId: $row->dispatch_sheet_id !== null ? (int) $row->dispatch_sheet_id : null,
            salesOrderId: $row->sales_order_id !== null ? (int) $row->sales_order_id : null,
            salesInvoiceId: $row->sales_invoice_id !== null ? (int) $row->sales_invoice_id : null,
            vehiclePlate: (string) ($row->vehicle_plate ?? ''),
            driver: (string) ($row->driver ?? ''),
            loadSummary: is_array($summary) ? $summary : [],
            status: (string) $row->status,
            odometerOut: $row->odometer_out !== null ? (int) $row->odometer_out : null,
            odometerIn: $row->odometer_in !== null ? (int) $row->odometer_in : null,
            securityUserId: $row->security_user_id !== null ? (int) $row->security_user_id : null,
            releasedAt: $row->released_at !== null ? (string) $row->released_at : null,
        );
    }
}
