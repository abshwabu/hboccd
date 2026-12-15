<?php

namespace App\Modules\Credit\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Credit\Contracts\AgingStatementServiceContract;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;

class AgingAndStatementsPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationGroup = 'Credit';

    protected static ?string $navigationLabel = 'Aging & Statements';

    protected static ?string $title = 'Receivables Aging & Customer Statements';

    protected static ?string $slug = 'credit-aging-statements';

    protected static string $view = 'filament.pages.credit-aging-statements';

    public ?int $statementCustomerId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'credit.accounts.view', $branchId)
            || app(AccessServiceContract::class)->can($user, 'parties.customers.view', $branchId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getAgingDataProperty(): ?array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        if ($branchId === null) {
            return null;
        }

        return app(AgingStatementServiceContract::class)->aging($branchId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getStatementDataProperty(): ?array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        if ($branchId === null || $this->statementCustomerId === null) {
            return null;
        }

        $now = CarbonImmutable::now('Africa/Addis_Ababa');

        return app(AgingStatementServiceContract::class)->statement(
            $branchId,
            $this->statementCustomerId,
            $now->subDays(30),
            $now,
        );
    }
}
