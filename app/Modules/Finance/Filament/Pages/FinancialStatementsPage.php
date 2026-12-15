<?php

namespace App\Modules\Finance\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Finance\Contracts\FinancialReportingServiceContract;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;

class FinancialStatementsPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Financial Statements & Tax';

    protected static ?string $title = 'Financial Statements, Tax Reports & Month-End';

    protected static ?string $slug = 'finance-reports';

    protected static string $view = 'filament.pages.finance-reports';

    public bool $consolidated = false;

    public string $fromDate = '';

    public string $toDate = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'finance.journals.view', $branchId);
    }

    public function mount(): void
    {
        $now = CarbonImmutable::now('Africa/Addis_Ababa');
        $this->fromDate = $now->startOfMonth()->toDateString();
        $this->toDate = $now->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    public function getReportsProperty(): array
    {
        $branchId = $this->consolidated ? null : app(BranchContextContract::class)->currentBranchId();
        $svc = app(FinancialReportingServiceContract::class);

        return [
            'trial_balance' => $svc->trialBalance($branchId, $this->toDate),
            'income_statement' => $svc->incomeStatement($branchId, $this->fromDate, $this->toDate),
            'balance_sheet' => $svc->balanceSheet($branchId, $this->toDate),
            'tax' => $svc->taxReports($branchId, $this->fromDate, $this->toDate),
        ];
    }
}
