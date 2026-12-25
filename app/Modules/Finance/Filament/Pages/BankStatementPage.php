<?php

namespace App\Modules\Finance\Filament\Pages;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Finance\Models\BankStatementLine;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BankStatementPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-building-library';

    protected static ?string $navigationGroup = 'Finance';

    protected static ?string $navigationLabel = 'Bank Statement';

    protected static ?string $title = 'Bank Statement';

    protected static ?string $slug = 'bank-statements';

    protected static string $view = 'filament.pages.bank-statement';

    public ?int $filterBankId = null;

    public ?int $filterBankAccountId = null;

    public ?string $filterDirection = null;

    public ?string $filterDateFrom = null;

    public ?string $filterDateTo = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }

        $branchId = app(BranchContextContract::class)->currentBranchId();
        $access = app(AccessServiceContract::class);

        return $access->can($user, 'finance.bank_confirmations.view', $branchId)
            || $access->can($user, 'finance.journals.view', $branchId);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('addTransaction')
                ->label('Add Transaction')
                ->icon('heroicon-o-plus')
                ->form([
                    Select::make('bank_account_id')
                        ->label('Bank')
                        ->options(fn (): array => $this->bankOptions())
                        ->searchable()
                        ->required(),
                    TextInput::make('sender_name')
                        ->label("Sender's Name")
                        ->maxLength(160)
                        ->required(),
                    DatePicker::make('statement_date')
                        ->label('Date')
                        ->default(now()->toDateString())
                        ->required(),
                    TextInput::make('reference')
                        ->label('Reference')
                        ->maxLength(120)
                        ->required(),
                    Select::make('entry_type')
                        ->label('Transaction Type')
                        ->options([
                            'credit' => 'Credit (Money In)',
                            'debit' => 'Debit (Money Out)',
                        ])
                        ->default('credit')
                        ->required(),
                    TextInput::make('amount')
                        ->label('Amount (ETB)')
                        ->numeric()
                        ->minValue(0.01)
                        ->required(),
                    TextInput::make('description')
                        ->label('Description / Notes')
                        ->maxLength(255),
                ])
                ->action(function (array $data): void {
                    $branchId = (int) (app(BranchContextContract::class)->currentBranchId() ?? 0);
                    $absAmount = Rounding::money((string) $data['amount']);
                    $isCredit = $data['entry_type'] === 'credit';

                    BankStatementLine::withoutGlobalScopes()->create([
                        'branch_id' => $branchId,
                        'bank_account_id' => (int) $data['bank_account_id'],
                        'sender_name' => (string) $data['sender_name'],
                        'statement_date' => (string) $data['statement_date'],
                        'reference' => (string) $data['reference'],
                        'description' => isset($data['description']) ? (string) $data['description'] : null,
                        'amount' => (string) ($isCredit ? $absAmount : $absAmount->negated()),
                        'credit' => $isCredit ? (string) $absAmount : '0.00',
                        'debit' => $isCredit ? '0.00' : (string) $absAmount,
                        'status' => BankStatementLine::STATUS_UNMATCHED,
                    ]);

                    Notification::make()
                        ->title('Bank transaction recorded')
                        ->success()
                        ->send();
                }),
            Action::make('exportCsv')
                ->label('Export Filtered CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->exportFilteredCsv()),
        ];
    }

    /**
     * Partner banks for filtering statements by Bank (combining all accounts under that bank).
     *
     * @return array<int, string>
     */
    public function bankFilterOptions(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        $bankIds = DB::table('bank_accounts')
            ->where('is_active', true)
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->distinct()
            ->pluck('bank_id')
            ->all();

        $query = DB::table('banks')
            ->where('is_active', true)
            ->when($bankIds !== [], static fn ($q) => $q->whereIn('id', $bankIds))
            ->orderBy('name');

        /** @var array<int, string> $options */
        $options = $query->get(['id', 'code', 'name'])
            ->mapWithKeys(static fn (object $row): array => [(int) $row->id => "{$row->name} ({$row->code})"])
            ->all();

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public function bankOptions(): array
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        $query = DB::table('bank_accounts')->where('is_active', true)->orderBy('account_name');
        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        /** @var array<int, string> $options */
        $options = $query->pluck('account_name', 'id')
            ->map(static fn (mixed $v): string => (string) $v)
            ->all();

        return $options;
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total_credit: string, total_debit: string, net: string}
     */
    public function getStatementDataProperty(): array
    {
        $bankNamesByAccountId = DB::table('bank_accounts')
            ->join('banks', 'banks.id', '=', 'bank_accounts.bank_id')
            ->pluck('banks.name', 'bank_accounts.id')
            ->map(static fn (mixed $v): string => (string) $v)
            ->all();
        $lines = $this->filteredQuery()->get();

        $totalCredit = BigDecimal::of('0.00');
        $totalDebit = BigDecimal::of('0.00');

        $rows = [];
        foreach ($lines as $line) {
            $credit = Rounding::money($line->credit);
            $debit = Rounding::money($line->debit);

            // Fallback for legacy rows created before debit/credit columns existed
            if ($credit->compareTo(BigDecimal::zero()) === 0 && $debit->compareTo(BigDecimal::zero()) === 0) {
                $amt = Rounding::money($line->amount);
                if ($amt->compareTo(BigDecimal::zero()) >= 0) {
                    $credit = $amt;
                } else {
                    $debit = $amt->negated();
                }
            }

            $totalCredit = $totalCredit->plus($credit);
            $totalDebit = $totalDebit->plus($debit);

            $rows[] = [
                'id' => $line->id,
                'date' => $line->statement_date->toDateString(),
                'bank' => $bankNamesByAccountId[$line->bank_account_id] ?? "Bank #{$line->bank_account_id}",
                'sender_name' => $line->sender_name ?? '—',
                'reference' => $line->reference,
                'description' => $line->description ?? '',
                'credit' => (string) $credit,
                'debit' => (string) $debit,
                'status' => $line->status,
            ];
        }

        return [
            'rows' => $rows,
            'total_credit' => (string) Rounding::money($totalCredit),
            'total_debit' => (string) Rounding::money($totalDebit),
            'net' => (string) Rounding::money($totalCredit->minus($totalDebit)),
        ];
    }

    public function exportFilteredCsv(): StreamedResponse
    {
        $data = $this->getStatementDataProperty();
        $filename = 'bank-statement-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(static function () use ($data): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['Date', 'Bank', "Sender's Name", 'Reference', 'Description', 'Credit (ETB)', 'Debit (ETB)', 'Status']);

            foreach ($data['rows'] as $row) {
                fputcsv($handle, [
                    $row['date'],
                    $row['bank'],
                    $row['sender_name'],
                    $row['reference'],
                    $row['description'],
                    $row['credit'],
                    $row['debit'],
                    $row['status'],
                ]);
            }

            fputcsv($handle, ['TOTAL', '', '', '', '', $data['total_credit'], $data['total_debit'], 'Net: '.$data['net']]);
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return Builder<BankStatementLine>
     */
    private function filteredQuery(): Builder
    {
        $branchId = app(BranchContextContract::class)->currentBranchId();

        return BankStatementLine::withoutGlobalScopes()
            ->when($branchId !== null, static fn (Builder $q) => $q->where('branch_id', $branchId))
            ->when($this->filterBankId !== null && $this->filterBankId > 0, function (Builder $q) use ($branchId): void {
                $accountIds = DB::table('bank_accounts')
                    ->where('bank_id', $this->filterBankId)
                    ->when($branchId !== null, static fn ($sub) => $sub->where('branch_id', $branchId))
                    ->pluck('id')
                    ->all();

                $q->whereIn('bank_account_id', $accountIds !== [] ? $accountIds : [0]);
            })
            ->when($this->filterBankAccountId !== null && $this->filterBankAccountId > 0, fn (Builder $q) => $q->where('bank_account_id', $this->filterBankAccountId))
            ->when($this->filterDirection === 'credit', static function (Builder $q): void {
                $q->where(static function (Builder $sub): void {
                    $sub->where('credit', '>', 0)
                        ->orWhere(static function (Builder $legacy): void {
                            $legacy->where('credit', 0)
                                ->where('debit', 0)
                                ->where('amount', '>', 0);
                        });
                });
            })
            ->when($this->filterDirection === 'debit', static function (Builder $q): void {
                $q->where(static function (Builder $sub): void {
                    $sub->where('debit', '>', 0)
                        ->orWhere(static function (Builder $legacy): void {
                            $legacy->where('credit', 0)
                                ->where('debit', 0)
                                ->where('amount', '<', 0);
                        });
                });
            })
            ->when($this->filterDateFrom !== null && $this->filterDateFrom !== '', fn (Builder $q) => $q->where('statement_date', '>=', $this->filterDateFrom))
            ->when($this->filterDateTo !== null && $this->filterDateTo !== '', fn (Builder $q) => $q->where('statement_date', '<=', $this->filterDateTo))
            ->orderBy('statement_date')
            ->orderBy('id');
    }
}
