<?php

namespace App\Modules\Sales\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Models\Payment;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Finance bank-confirmation queue: unconfirmed bank payments awaiting statement verification.
 */
class BankConfirmationQueuePage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-building-library';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Bank Confirmation Queue';

    protected static ?string $slug = 'bank-confirmation-queue';

    protected static ?int $navigationSort = 25;

    protected static string $view = 'sales::bank-confirmation-queue';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (app(AccessServiceContract::class)->can($user, 'finance.receipts.post')
                || app(AccessServiceContract::class)->can($user, 'sales.invoices.approve'));
    }

    public function confirmPayment(int $paymentId): void
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return;
        }

        /** @var Payment $payment */
        $payment = Payment::withoutGlobalScopes()->findOrFail($paymentId);
        app(DepotSalesServiceContract::class)->confirmBankPayment($payment, $user);

        Notification::make()
            ->title("Bank payment {$payment->payment_no} confirmed")
            ->success()
            ->send();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);

        $pending = $branchId > 0
            ? Payment::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->where('method', Payment::METHOD_BANK)
                ->where('status', Payment::STATUS_UNCONFIRMED)
                ->with('invoice')
                ->orderBy('created_at')
                ->get()
            : collect();

        return [
            'pendingPayments' => $pending,
        ];
    }
}
