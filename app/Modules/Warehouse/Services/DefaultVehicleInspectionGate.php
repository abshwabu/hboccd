<?php

namespace App\Modules\Warehouse\Services;

use App\Models\User;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\DTOs\ChecklistStatusDTO;
use App\Modules\Warehouse\Contracts\VehicleInspectionGate;
use App\Modules\Warehouse\Models\DispatchSheet;
use DomainException;

/**
 * Default pre-trip inspection gate using Module 06's ChecklistService (template: pre_trip_inspection).
 * Failed inspection blocks gate-out. Module 15 enriches with fleet data.
 */
class DefaultVehicleInspectionGate implements VehicleInspectionGate
{
    public function __construct(
        private readonly ChecklistServiceContract $checklists,
    ) {}

    public function inspect(
        int $branchId,
        int $dispatchSheetId,
        array $answers,
        User $inspector,
    ): ChecklistStatusDTO {
        /** @var DispatchSheet $sheet */
        $sheet = DispatchSheet::withoutGlobalScopes()->findOrFail($dispatchSheetId);

        return $this->checklists->recordRun('pre_trip_inspection', $sheet, $branchId, $answers, $inspector);
    }

    public function assertPassed(int $dispatchSheetId): void
    {
        /** @var DispatchSheet $sheet */
        $sheet = DispatchSheet::withoutGlobalScopes()->findOrFail($dispatchSheetId);

        if (! $this->checklists->isComplete('pre_trip_inspection', $sheet)) {
            throw new DomainException("Pre-trip vehicle inspection failed or is incomplete for dispatch sheet {$sheet->sheet_no}; gate-out is blocked.");
        }
    }
}
