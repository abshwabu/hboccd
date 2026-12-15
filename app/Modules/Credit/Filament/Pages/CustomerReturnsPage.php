<?php

namespace App\Modules\Credit\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Credit\Contracts\CustomerReturnServiceContract;
use App\Modules\Credit\Models\CustomerReturn;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class CustomerReturnsPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrow-uturn-left';

    protected static ?string $navigationGroup = 'Credit';

    protected static ?string $navigationLabel = 'Customer Returns';

    protected static ?string $title = 'Customer Returns Workflow (CUS-07)';

    protected static ?string $slug = 'credit-returns';

    protected static string $view = 'filament.pages.credit-returns';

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
     * @return list<CustomerReturn>
     */
    public function getReturnsProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $query = CustomerReturn::withoutGlobalScopes()->orderByDesc('id');
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->limit(50)->get()->all();
    }

    public function approveReturn(int $returnId): void
    {
        /** @var User $user */
        $user = auth()->user();
        /** @var CustomerReturn $ret */
        $ret = CustomerReturn::withoutGlobalScopes()->findOrFail($returnId);

        try {
            app(CustomerReturnServiceContract::class)->approveReturn($ret, $user);
            Notification::make()->title("Return {$ret->return_no} approved")->success()->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function issueCredit(int $returnId, string $target = 'invoice_balance'): void
    {
        /** @var User $user */
        $user = auth()->user();
        /** @var CustomerReturn $ret */
        $ret = CustomerReturn::withoutGlobalScopes()->findOrFail($returnId);

        try {
            $updated = app(CustomerReturnServiceContract::class)->issueCreditNote($ret, $user, $target);
            Notification::make()->title("Credit note {$updated->credit_note_no} issued")->success()->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
