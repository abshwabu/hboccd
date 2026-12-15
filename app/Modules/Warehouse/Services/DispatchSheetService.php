<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\Contracts\SignoffServiceContract;
use App\Modules\Warehouse\Contracts\DispatchSheetServiceContract;
use App\Modules\Warehouse\Contracts\PickListServiceContract;
use App\Modules\Warehouse\Events\VanLoadReleased;
use App\Modules\Warehouse\Models\DispatchSheet;
use App\Modules\Warehouse\Models\PickLine;
use App\Modules\Warehouse\Models\PickList;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DispatchSheetService implements DispatchSheetServiceContract
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly ChecklistServiceContract $checklists,
        private readonly SignoffServiceContract $signoffs,
        private readonly PickListServiceContract $pickLists,
    ) {}

    public function createFromPickList(PickList $pickList, array $data, User $loader): DispatchSheet
    {
        if (! in_array($pickList->status, [PickList::STATUS_VERIFIED, PickList::STATUS_LOADED], true)) {
            throw new DomainException("Pick list {$pickList->pick_no} must be verified before creating a dispatch sheet (current: {$pickList->status}).");
        }

        $vehiclePlate = trim($data['vehicle_id']);
        $driverName = trim($data['driver_or_salesman']);
        if ($vehiclePlate === '' || $driverName === '') {
            throw new InvalidArgumentException('Both vehicle_id (plate) and driver_or_salesman are required.');
        }

        $dispatchType = $data['dispatch_type'] ?? match ($pickList->source_type) {
            PickList::SOURCE_VAN_LOAD => DispatchSheet::TYPE_VAN_LOAD,
            PickList::SOURCE_SALES_ORDER => DispatchSheet::TYPE_DEPOT_PICKUP,
            PickList::SOURCE_STOCK_TRANSFER => DispatchSheet::TYPE_STOCK_TRANSFER,
            default => DispatchSheet::TYPE_DELIVERY,
        };

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($pickList, $data, $loader, $vehiclePlate, $driverName, $dispatchType, $now): DispatchSheet {
            $pickList->loadMissing('lines');

            $openingFullGoods = $pickList->lines->map(static fn (PickLine $l): array => [
                'product_id' => $l->product_id,
                'batch_id' => $l->batch_id,
                'qty_units' => (int) ($l->verified_units ?? $l->picked_units ?? $l->qty_units),
            ])->values()->all();

            // Derive default drops in reverse load order (last drop first) if not explicitly provided
            $drops = $data['drops'] ?? array_map(
                static fn (PickLine $l): array => [
                    'drop_sequence' => $l->drop_sequence,
                    'product_id' => $l->product_id,
                    'qty_units' => (int) ($l->verified_units ?? $l->picked_units ?? $l->qty_units),
                ],
                $this->pickLists->loadOrderLines($pickList),
            );

            $branchCode = (string) (DB::table('branches')->where('id', $pickList->branch_id)->value('code') ?? 'BR');
            $seq = DispatchSheet::withoutGlobalScopes()->where('branch_id', $pickList->branch_id)->count() + 1;
            $sheetNo = sprintf('DSP-%s-%s-%06d', $branchCode, $now->format('Y'), $seq);

            /** @var DispatchSheet $sheet */
            $sheet = DispatchSheet::withoutGlobalScopes()->create([
                'sheet_no' => $sheetNo,
                'branch_id' => $pickList->branch_id,
                'pick_list_id' => $pickList->id,
                'dispatch_type' => $dispatchType,
                'vehicle_id' => $vehiclePlate,
                'driver_or_salesman' => $driverName,
                'driver_user_id' => $data['driver_user_id'] ?? null,
                'route' => $data['route'] ?? $pickList->truck_route_ref,
                'drops' => $drops,
                'seal_no' => isset($data['seal_no']) ? trim((string) $data['seal_no']) : null,
                'loaded_by' => $loader->id,
                'checker_id' => $pickList->verifier_id,
                'opening_full_goods' => $openingFullGoods,
                'empties_issued' => $data['empties_issued'] ?? [],
                'space_kept_for_returns' => (bool) ($data['space_kept_for_returns'] ?? false),
                'status' => DispatchSheet::STATUS_LOADING,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($pickList->status === PickList::STATUS_VERIFIED) {
                $this->pickLists->markLoaded($pickList, $loader);
            }

            return $sheet->refresh();
        });
    }

    public function completeJointLoadAndSignoff(
        DispatchSheet $sheet,
        array $checklistAnswers,
        User $storekeeper,
        string $storekeeperSecret,
        string $driverOrCustomerName,
        ?User $driverUser = null,
        ?string $driverSecret = null,
    ): DispatchSheet {
        if (! in_array($sheet->status, [DispatchSheet::STATUS_DRAFT, DispatchSheet::STATUS_LOADING], true)) {
            throw new DomainException("Dispatch sheet {$sheet->sheet_no} cannot be signed off in status [{$sheet->status}].");
        }

        if ($driverUser !== null && $driverUser->id === $storekeeper->id) {
            throw new DomainException('Joint loading count requires two distinct people (storekeeper and driver/salesman).');
        }

        return DB::transaction(function () use ($sheet, $checklistAnswers, $storekeeper, $storekeeperSecret, $driverOrCustomerName, $driverUser): DispatchSheet {
            // 1. Mandatory dispatch_loadout checklist
            $checklistStatus = $this->checklists->recordRun('dispatch_loadout', $sheet, $sheet->branch_id, $checklistAnswers, $storekeeper);
            if (! $checklistStatus->isComplete) {
                throw new DomainException('All mandatory dispatch load-out checklist items must be ticked before sign-off.');
            }

            // 2. Storekeeper signature in document_signoffs
            $this->signoffs->recordUserSignoff(
                document: $sheet,
                branchId: $sheet->branch_id,
                roleLabel: 'storekeeper',
                signer: $storekeeper,
                method: 'password_reentry',
                secret: $storekeeperSecret,
            );

            // 3. Driver/salesman OR customer delivery-note signature in document_signoffs
            $this->signoffs->recordDriverSignoff(
                document: $sheet,
                branchId: $sheet->branch_id,
                driverName: trim($driverOrCustomerName),
                ticked: true,
                recordedBy: $driverUser ?? $storekeeper,
            );

            $sheet->forceFill([
                'checker_id' => $storekeeper->id,
                'checklist_run_id' => $checklistStatus->runId,
                'status' => DispatchSheet::STATUS_SIGNED_OFF,
            ])->save();

            return $sheet->refresh();
        });
    }

    public function dispatch(DispatchSheet $sheet, User $dispatcher, bool $consumeReservations = false): DispatchSheet
    {
        $canDispatch = $this->access->can($dispatcher, 'warehouse.stock.approve', $sheet->branch_id)
            || $this->access->can($dispatcher, 'van.loads.create', $sheet->branch_id)
            || $this->access->can($dispatcher, 'sales.orders.view', $sheet->branch_id)
            || $this->access->can($dispatcher, 'receiving.gate_logs.create', $sheet->branch_id);

        if (! $canDispatch) {
            throw new AuthorizationException('You do not have permission to dispatch vehicles.');
        }

        if ($sheet->status !== DispatchSheet::STATUS_SIGNED_OFF) {
            throw new DomainException("Dispatch sheet {$sheet->sheet_no} must complete checklist and joint sign-off before dispatch (current: {$sheet->status}).");
        }

        $this->checklists->assertComplete('dispatch_loadout', $sheet);

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return DB::transaction(function () use ($sheet, $dispatcher, $consumeReservations, $now): DispatchSheet {
            $pickList = $sheet->pickList;
            if ($pickList !== null && $pickList->status !== PickList::STATUS_RELEASED) {
                $this->pickLists->releasePickList($pickList, $dispatcher, $consumeReservations);
            }

            $sheet->forceFill([
                'status' => DispatchSheet::STATUS_DISPATCHED,
                'dispatched_at' => $now,
            ])->save();

            if ($sheet->dispatch_type === DispatchSheet::TYPE_VAN_LOAD) {
                VanLoadReleased::dispatch(
                    $sheet->branch_id,
                    $sheet->id,
                    $sheet->sheet_no,
                    $sheet->pick_list_id,
                    $pickList?->source_id,
                    $sheet->vehicle_id,
                    $sheet->driver_or_salesman,
                    $sheet->route,
                    $sheet->opening_full_goods ?? [],
                    $sheet->empties_issued ?? [],
                    $dispatcher->id,
                );
            }

            return $sheet->refresh();
        });
    }
}
