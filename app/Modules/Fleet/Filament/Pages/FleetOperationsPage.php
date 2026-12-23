<?php

namespace App\Modules\Fleet\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Fleet\Contracts\FleetVehicleServiceContract;
use App\Modules\Fleet\Models\FuelLog;
use App\Modules\Fleet\Models\Incident;
use App\Modules\Fleet\Models\Vehicle;
use App\Modules\Fleet\Models\WorkOrder;
use Filament\Pages\Page;

class FleetOperationsPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Fleet';

    protected static ?string $navigationLabel = 'Fleet Operations';

    protected static ?string $title = 'Fleet Register, Expiry Board, Fuel, Work Orders & Incidents';

    protected static ?string $slug = 'fleet-operations';

    protected static string $view = 'filament.pages.fleet-operations';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'fleet.vehicles.view', $branchId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getSummaryProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        $vehiclesQuery = Vehicle::withoutGlobalScopes()->orderBy('plate');
        $fuelQuery = FuelLog::withoutGlobalScopes()->orderByDesc('date')->limit(20);
        $workOrdersQuery = WorkOrder::withoutGlobalScopes()->orderByDesc('id')->limit(20);
        $incidentsQuery = Incident::withoutGlobalScopes()->orderByDesc('occurred_at')->limit(20);

        if ($branchId !== null) {
            $vehiclesQuery->where('branch_id', $branchId);
            $fuelQuery->where('branch_id', $branchId);
            $workOrdersQuery->where('branch_id', $branchId);
            $incidentsQuery->where('branch_id', $branchId);
        }

        $expiries = $branchId !== null
            ? app(FleetVehicleServiceContract::class)->expiringDocumentAlerts($branchId)
            : [];

        return [
            'vehicles' => $vehiclesQuery->get()->all(),
            'expiry_alerts' => $expiries,
            'fuel_logs' => $fuelQuery->get()->all(),
            'work_orders' => $workOrdersQuery->get()->all(),
            'incidents' => $incidentsQuery->get()->all(),
        ];
    }
}
