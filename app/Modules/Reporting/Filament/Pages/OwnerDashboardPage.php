<?php

namespace App\Modules\Reporting\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Reporting\Contracts\OwnerDashboardContract;
use Filament\Pages\Page;

class OwnerDashboardPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?string $navigationLabel = 'Owner Dashboard';

    protected static ?string $title = 'Executive Owner Dashboard';

    protected static ?string $slug = 'owner-dashboard';

    protected static string $view = 'filament.pages.owner-dashboard';

    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public bool $consolidated = true;

    public function mount(): void
    {
        if ($this->dateFrom === null) {
            $this->dateFrom = now()->startOfMonth()->toDateString();
        }
        if ($this->dateTo === null) {
            $this->dateTo = now()->toDateString();
        }
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'reporting.reports.view', $branchId);
    }

    /**
     * @return array<string, mixed>
     */
    public function getDashboardProperty(): array
    {
        $branchId = $this->consolidated ? null : app(BranchContextContract::class)->currentBranchId();
        $from = $this->dateFrom ?? now()->startOfMonth()->toDateString();
        $to = $this->dateTo ?? now()->toDateString();

        return app(OwnerDashboardContract::class)->summary($branchId, $from, $to);
    }
}
