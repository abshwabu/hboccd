<?php

namespace App\Modules\Finance\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Finance\Models\OperatingExpense;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Str;

class OperatingExpensesPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Expenses';

    protected static ?string $title = 'Operating Expenses';

    protected static ?string $slug = 'expenses';

    protected static string $view = 'filament.pages.operating-expenses';

    /** @var array<string, string> */
    public const array CATEGORIES = [
        'transport' => 'Transport',
        'loading_unloading' => 'Loading & Unloading',
        'utilities' => 'Utilities',
        'office_supplies' => 'Office Supplies',
        'repairs' => 'Repairs & Maintenance',
        'fuel' => 'Fuel',
        'other' => 'Other',
    ];

    public string $filterCategory = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();
        $access = app(AccessServiceContract::class);

        return $access->can($user, 'finance.journals.view', $branchId)
            || $access->can($user, 'finance.receipts.view', $branchId);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('addExpense')
                ->label('Record Expense')
                ->icon('heroicon-o-plus')
                ->form([
                    Select::make('category')
                        ->label('Category')
                        ->options(self::CATEGORIES)
                        ->default('transport')
                        ->required(),
                    Select::make('payment_method')
                        ->label('Payment Method')
                        ->options([
                            'petty_cash' => 'Petty Cash',
                            'cash' => 'Cash',
                            'bank' => 'Bank Transfer',
                        ])
                        ->default('petty_cash')
                        ->required(),
                    TextInput::make('amount')
                        ->label('Amount (ETB)')
                        ->numeric()
                        ->minValue(0.01)
                        ->required(),
                    Textarea::make('description')
                        ->label('Description')
                        ->rows(2)
                        ->required(),
                    FileUpload::make('receipt_attachment')
                        ->label('Receipt Picture')
                        ->disk('local')
                        ->directory('expenses/receipts')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                        ->maxSize(5120)
                        ->imagePreviewHeight('140'),
                ])
                ->action(function (array $data): void {
                    $user = auth()->user();
                    if (! $user instanceof User) {
                        return;
                    }

                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                    $expenseNo = 'EXP-'.now()->format('Ymd').'-'.strtoupper(Str::random(4));
                    $amount = (string) Rounding::money((string) $data['amount']);

                    OperatingExpense::withoutGlobalScopes()->create([
                        'expense_no' => $expenseNo,
                        'branch_id' => $branchId,
                        'category' => (string) $data['category'],
                        'account_code' => '6070',
                        'payment_method' => (string) $data['payment_method'],
                        'amount' => $amount,
                        'receipt_attachment' => isset($data['receipt_attachment']) ? (string) $data['receipt_attachment'] : null,
                        'description' => (string) $data['description'],
                        'status' => OperatingExpense::STATUS_DRAFT,
                        'created_by' => $user->id,
                    ]);

                    Notification::make()
                        ->title("Expense {$expenseNo} recorded ({$amount} ETB)")
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total_etb: string}
     */
    public function getExpensesDataProperty(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        $expenses = OperatingExpense::withoutGlobalScopes()
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->when($this->filterCategory !== '', fn ($q) => $q->where('category', $this->filterCategory))
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        $total = BigDecimal::of('0.00');
        $rows = [];
        foreach ($expenses as $expense) {
            $amt = Rounding::money($expense->amount);
            $total = $total->plus($amt);

            $rows[] = [
                'expense_no' => $expense->expense_no,
                'category' => self::CATEGORIES[$expense->category] ?? ucfirst(str_replace('_', ' ', $expense->category)),
                'payment_method' => ucfirst(str_replace('_', ' ', $expense->payment_method)),
                'description' => $expense->description,
                'amount' => (string) $amt,
                'has_receipt' => filled($expense->receipt_attachment),
                'status' => $expense->status,
            ];
        }

        return [
            'rows' => $rows,
            'total_etb' => (string) Rounding::money($total),
        ];
    }
}
