<?php

namespace App\Modules\Finance\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\AccountMapping;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class AccountMappingsPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Account Mappings';

    protected static ?string $title = 'Automatic Posting Account Mappings';

    protected static ?string $slug = 'finance-account-mappings';

    protected static string $view = 'filament.pages.finance-account-mappings';

    public string $eventKey = 'GoodsReceiptPosted';

    public ?int $debitAccountId = null;

    public ?int $creditAccountId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();

        return app(AccessServiceContract::class)->can($user, 'finance.journals.view', $branchId);
    }

    /**
     * @return list<AccountMapping>
     */
    public function getMappingsProperty(): array
    {
        return AccountMapping::query()->orderBy('event_key')->get()->all();
    }

    /**
     * @return array<int, string>
     */
    public function getAccountsOptionsProperty(): array
    {
        return Account::query()
            ->where('is_postable', true)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(static fn (Account $a): array => [$a->id => "{$a->code} — {$a->name}"])
            ->all();
    }

    public function saveMapping(): void
    {
        if ($this->debitAccountId === null || $this->creditAccountId === null) {
            Notification::make()->title('Select debit and credit accounts')->danger()->send();

            return;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();
        AccountMapping::query()->updateOrCreate(
            ['event_key' => $this->eventKey, 'branch_id' => $branchId],
            ['debit_account_id' => $this->debitAccountId, 'credit_account_id' => $this->creditAccountId],
        );

        Notification::make()->title("Mapping saved for {$this->eventKey}")->success()->send();
    }
}
