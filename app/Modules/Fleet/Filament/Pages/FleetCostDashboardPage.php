<?php

namespace App\Modules\Fleet\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Fleet\Contracts\FleetCostReportContract;
use Filament\Pages\Page;

class FleetCostDashboardPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationGroup = 'Fleet';

    protected static ?string $navigationLabel = 'Fleet Cost Dashboard';

    protected static ?string $title = 'Fleet Cost Dashboard (Depot vs Van vs Delivery)';

    protected static ?string $slug = 'fleet-cost-dashboard';

    protected static string $view = 'filament.pages.fleet-cost-dashboard';

    public string $period = '';

    public function mount(): void
    {
        if ($this->period === '') {
            $this->period = now()->format('Y-m');
        }
    }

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
    public function getReportProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $period = $this->period !== '' ? $this->period : now()->format('Y-m');

        if ($branchId === null) {
            return [
                'period' => $period,
                'vehicles' => [],
                'channels' => [],
            ];
        }

        return app(FleetCostReportContract::class)->monthlySummary($branchId, $period);
    }
}
