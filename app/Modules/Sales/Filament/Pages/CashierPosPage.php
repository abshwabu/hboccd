<?php

namespace App\Modules\Sales\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\SalesInvoice;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

/**
 * Fast keyboard-entry, barcode-friendly back-office cashier counter screen.
 */
class CashierPosPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Cashier Counter (POS)';

    protected static ?string $slug = 'cashier-pos';

    protected static ?int $navigationSort = 5;

    protected static string $view = 'sales::cashier-pos';

    public string $barcodeQuery = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (app(AccessServiceContract::class)->can($user, 'finance.receipts.create')
                || app(AccessServiceContract::class)->can($user, 'sales.invoices.view'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recordPayment')
                ->label('Record Payment (F2)')
                ->icon('heroicon-o-banknotes')
                ->form(function (): array {
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);

                    return [
                        Select::make('invoice_id')
                            ->label('Invoice # / FS #')
                            ->options(fn (): array => SalesInvoice::withoutGlobalScopes()
                                ->where('branch_id', $branchId)
                                ->whereIn('status', [SalesInvoice::STATUS_DRAFT, SalesInvoice::STATUS_POSTED])
                                ->orderByDesc('id')
                                ->limit(50)
                                ->get()
                                ->mapWithKeys(static fn (SalesInvoice $inv): array => [
                                    $inv->id => "{$inv->invoice_no} (Due: {$inv->net_due} ETB)",
                                ])
                                ->all())
                            ->searchable()
                            ->required(),
                        Select::make('method')
                            ->label('Payment Method (No Mobile Money)')
                            ->options([
                                Payment::METHOD_CASH => 'Cash',
                                Payment::METHOD_BANK => 'Bank Transfer (Finance confirms)',
                                Payment::METHOD_CHEQUE => 'Cheque (Approved accounts only)',
                                Payment::METHOD_PREPAID => 'Prepaid Balance',
                                Payment::METHOD_CREDIT => 'Credit (Within limit)',
                            ])
                            ->default(Payment::METHOD_CASH)
                            ->required(),
                        TextInput::make('amount')->label('Amount (ETB)')->numeric()->required(),
                        Select::make('bank_account_id')
                            ->label('Bank Account (required for Bank)')
                            ->options(fn (): array => DB::table('bank_accounts')
                                ->where('branch_id', $branchId)
                                ->where('is_active', true)
                                ->pluck('account_name', 'id')
                                ->map(static fn (mixed $v): string => (string) $v)
                                ->all())
                            ->nullable(),
                        TextInput::make('transaction_ref')->label('Bank Transaction Ref')->maxLength(100),
                    ];
                })
                ->action(function (array $data): void {
                    $user = auth()->user();
                    if (! $user instanceof User) {
                        return;
                    }

                    /** @var SalesInvoice $invoice */
                    $invoice = SalesInvoice::withoutGlobalScopes()->findOrFail((int) $data['invoice_id']);

                    $payment = app(DepotSalesServiceContract::class)->recordPayment($invoice, [
                        'method' => (string) $data['method'],
                        'amount' => (string) $data['amount'],
                        'bank_account_id' => isset($data['bank_account_id']) && $data['bank_account_id'] !== '' ? (int) $data['bank_account_id'] : null,
                        'transaction_ref' => isset($data['transaction_ref']) ? (string) $data['transaction_ref'] : null,
                    ], $user);

                    Notification::make()
                        ->title("Payment {$payment->payment_no} recorded ({$payment->status})")
                        ->body("{$payment->amount} ETB via {$payment->method}")
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);

        $invoices = $branchId > 0
            ? SalesInvoice::withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->when(trim($this->barcodeQuery) !== '', function ($q): void {
                    $term = '%'.trim($this->barcodeQuery).'%';
                    $q->where(static function ($sub) use ($term): void {
                        $sub->where('invoice_no', 'like', $term)
                            ->orWhere('fs_number', 'like', $term)
                            ->orWhere('walk_in_id_number', 'like', $term);
                    });
                })
                ->orderByDesc('id')
                ->limit(25)
                ->get()
            : collect();

        $uncollected = $branchId > 0
            ? app(DepotSalesServiceContract::class)->uncollectedPaidOrders($branchId)
            : [];

        $term = trim($this->barcodeQuery);
        $products = DB::table('products')
            ->where('status', 'active')
            ->when($term !== '', static function ($q) use ($term): void {
                $like = '%'.$term.'%';
                $q->where(static function ($sub) use ($like): void {
                    $sub->where('code', 'like', $like)
                        ->orWhere('name', 'like', $like)
                        ->orWhere('brand', 'like', $like);
                });
            })
            ->orderBy('code')
            ->limit(100)
            ->get(['id', 'code', 'name', 'brand', 'pack_size', 'units_per_case', 'is_returnable']);

        $stockByProduct = $branchId > 0 && $products->isNotEmpty()
            ? DB::table('stock_balances')
                ->where('branch_id', $branchId)
                ->where('status', 'available')
                ->whereIn('product_id', $products->pluck('id')->all())
                ->groupBy('product_id')
                ->selectRaw('product_id, SUM(quantity_units) as available_units')
                ->pluck('available_units', 'product_id')
                ->all()
            : [];

        $productList = $products->map(static function (object $p) use ($stockByProduct): array {
            $units = (int) ($stockByProduct[$p->id] ?? 0);
            $upc = max(1, (int) $p->units_per_case);

            return [
                'id' => (int) $p->id,
                'code' => (string) $p->code,
                'name' => (string) $p->name,
                'brand' => (string) $p->brand,
                'pack_size' => (string) $p->pack_size,
                'units_per_case' => $upc,
                'is_returnable' => (bool) $p->is_returnable,
                'available_cases' => intdiv($units, $upc),
                'available_loose' => $units % $upc,
            ];
        })->all();

        return [
            'invoices' => $invoices,
            'uncollected' => $uncollected,
            'products' => $productList,
        ];
    }
}
