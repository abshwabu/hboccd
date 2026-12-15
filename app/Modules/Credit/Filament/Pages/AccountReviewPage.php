<?php

namespace App\Modules\Credit\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Credit\Contracts\CreditControlServiceContract;
use App\Modules\Credit\Models\CreditException;
use Carbon\CarbonImmutable;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class AccountReviewPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = 'Credit';

    protected static ?string $navigationLabel = 'Account Reviews & Exceptions';

    protected static ?string $title = 'Credit Account Reviews & Exceptions';

    protected static ?string $slug = 'credit-account-reviews';

    protected static string $view = 'filament.pages.account-review';

    public string $nextReviewDate = '';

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

    public function mount(): void
    {
        $this->nextReviewDate = CarbonImmutable::now('Africa/Addis_Ababa')->addMonths(3)->toDateString();
    }

    /**
     * @return list<array{customer_id: int, code: string, name: string, credit_limit: string, terms_days: int, next_review_date: ?string, credit_blocked_at: ?string}>
     */
    public function getDueAccountsProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        if ($branchId === null) {
            return [];
        }

        return app(CreditControlServiceContract::class)->accountsDueForReview($branchId);
    }

    /**
     * @return list<CreditException>
     */
    public function getPendingExceptionsProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        $query = CreditException::withoutGlobalScopes()
            ->where('status', CreditException::STATUS_PENDING)
            ->orderByDesc('id');

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return $query->limit(30)->get()->all();
    }

    public function markReviewed(int $customerId): void
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();
        if ($branchId === null) {
            return;
        }

        /** @var User $user */
        $user = auth()->user();
        $nextDate = CarbonImmutable::parse($this->nextReviewDate !== '' ? $this->nextReviewDate : now()->addMonths(3)->toDateString());

        app(CreditControlServiceContract::class)->completeAccountReview($branchId, $customerId, $nextDate, $user);

        Notification::make()->title('Account review recorded')->success()->send();
    }

    public function approveException(int $exceptionId): void
    {
        /** @var User $user */
        $user = auth()->user();
        /** @var CreditException $exception */
        $exception = CreditException::withoutGlobalScopes()->findOrFail($exceptionId);

        try {
            app(CreditControlServiceContract::class)->approveException($exception, $user);
            Notification::make()->title('Credit exception approved')->success()->send();
        } catch (DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
