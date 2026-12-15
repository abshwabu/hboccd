<?php

namespace App\Modules\Credit\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Credit\Contracts\CollectionServiceContract;
use App\Modules\Credit\Models\Cheque;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class CollectionsAndChequesPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Credit';

    protected static ?string $navigationLabel = 'Collections & Cheques';

    protected static ?string $title = 'Blocked Customers, Receipts & Cheque Register';

    protected static ?string $slug = 'credit-collections';

    protected static string $view = 'filament.pages.credit-collections';

    public ?int $customerId = null;

    public string $method = 'cash';

    public string $amount = '0.00';

    public string $transactionRef = '';

    public string $chequeNo = '';

    public string $chequeBank = '';

    public string $chequeDueDate = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'credit.accounts.view', $branchId)
            || app(AccessServiceContract::class)->can($user, 'finance.receipts.view', $branchId);
    }

    /**
     * @return list<array{id: int, code: string, name: string, credit_blocked_at: string}>
     */
    public function getBlockedCustomersProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        if ($branchId === null) {
            return [];
        }

        return DB::table('customers')
            ->where('branch_id', $branchId)
            ->whereNotNull('credit_blocked_at')
            ->orderByDesc('credit_blocked_at')
            ->get(['id', 'code', 'name', 'credit_blocked_at'])
            ->map(static fn (object $c): array => [
                'id' => (int) $c->id,
                'code' => (string) $c->code,
                'name' => (string) $c->name,
                'credit_blocked_at' => (string) $c->credit_blocked_at,
            ])->values()->all();
    }

    /**
     * @return list<Cheque>
     */
    public function getChequesProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $query = Cheque::withoutGlobalScopes()->orderByDesc('id');
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->limit(50)->get()->all();
    }

    public function recordReceipt(): void
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        if ($branchId === null || $this->customerId === null) {
            Notification::make()->title('Select customer and branch')->danger()->send();

            return;
        }

        /** @var User $user */
        $user = auth()->user();

        try {
            $res = app(CollectionServiceContract::class)->recordReceipt(
                $branchId,
                $this->customerId,
                $this->method,
                $this->amount,
                $user,
                [
                    'transaction_ref' => $this->transactionRef !== '' ? $this->transactionRef : null,
                    'cheque_no' => $this->chequeNo !== '' ? $this->chequeNo : null,
                    'bank' => $this->chequeBank !== '' ? $this->chequeBank : null,
                    'due_date' => $this->chequeDueDate !== '' ? $this->chequeDueDate : null,
                ],
            );

            Notification::make()->title("Receipt {$res['payment_no']} recorded ({$res['status']})")->success()->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function markChequeCleared(int $chequeId): void
    {
        /** @var User $user */
        $user = auth()->user();
        /** @var Cheque $cheque */
        $cheque = Cheque::withoutGlobalScopes()->findOrFail($chequeId);
        app(CollectionServiceContract::class)->clearCheque($cheque, $user);
        Notification::make()->title("Cheque {$cheque->cheque_no} cleared")->success()->send();
    }

    public function markChequeBounced(int $chequeId): void
    {
        /** @var User $user */
        $user = auth()->user();
        /** @var Cheque $cheque */
        $cheque = Cheque::withoutGlobalScopes()->findOrFail($chequeId);
        app(CollectionServiceContract::class)->bounceCheque($cheque, 'Marked bounced by Finance', $user, true);
        Notification::make()->title("Cheque {$cheque->cheque_no} bounced and allocation reversed")->warning()->send();
    }
}
