<?php

namespace App\Modules\Purchasing\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Purchasing\Contracts\SupplierPaymentServiceContract;
use App\Modules\Purchasing\Filament\Resources\SupplierPaymentResource\Pages;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class SupplierPaymentResource extends Resource
{
    protected static ?string $model = SupplierPayment::class;

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?int $navigationSort = 40;

    /**
     * @return array<int, string>
     */
    public static function approvedInvoiceOptions(): array
    {
        /** @var array<int, string> $options */
        $options = DB::table('supplier_invoices')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'supplier_invoices.supplier_id')
            ->where('supplier_invoices.status', SupplierInvoice::STATUS_APPROVED)
            ->orderByDesc('supplier_invoices.id')
            ->get([
                'supplier_invoices.id',
                'supplier_invoices.supplier_invoice_no',
                'supplier_invoices.total_i',
                'suppliers.name as supplier_name',
            ])
            ->mapWithKeys(static fn (object $row): array => [
                (int) $row->id => "{$row->supplier_invoice_no} — {$row->supplier_name} (Payable ETB {$row->total_i})",
            ])
            ->all();

        return $options;
    }

    /**
     * Pre-fill payment amounts and method from an approved Supplier Invoice.
     *
     * @return array<string, mixed>
     */
    public static function prefillDataFromInvoice(int $invoiceId): array
    {
        $invoice = DB::table('supplier_invoices')
            ->where('id', $invoiceId)
            ->first(['id', 'payment_method', 'total_i', 'total_h']);

        if ($invoice === null) {
            return [];
        }

        $method = match ((string) $invoice->payment_method) {
            'cheque' => SupplierPayment::METHOD_CHEQUE,
            'cash' => SupplierPayment::METHOD_CASH,
            default => SupplierPayment::METHOD_BANK,
        };

        return [
            'supplier_invoice_id' => (int) $invoice->id,
            'method' => $method,
            'amount_paid' => (string) $invoice->total_i,
            'withholding_amount' => (string) $invoice->total_h,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function bankAccountOptions(): array
    {
        /** @var array<int, string> $options */
        $options = DB::table('bank_accounts')
            ->where('is_active', true)
            ->orderBy('account_name')
            ->get(['id', 'account_name', 'account_no'])
            ->mapWithKeys(static fn (object $row): array => [(int) $row->id => "{$row->account_name} ({$row->account_no})"])
            ->all();

        return $options;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Payment Details')
                ->description('Pick an approved Bottler Invoice — Payable (G - H) and 3% WHT fill automatically. Only enter Bank Account, Tx/Cheque Ref, and attach the Receipt Picture.')
                ->schema([
                    Forms\Components\Select::make('supplier_invoice_id')
                        ->label('Approved Supplier Invoice')
                        ->options(fn (): array => self::approvedInvoiceOptions())
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(static function (?string $state, Set $set): void {
                            if ($state === null || $state === '') {
                                return;
                            }
                            $prefill = self::prefillDataFromInvoice((int) $state);
                            if (isset($prefill['method'])) {
                                $set('method', $prefill['method']);
                            }
                            if (isset($prefill['amount_paid'])) {
                                $set('amount_paid', $prefill['amount_paid']);
                            }
                            if (isset($prefill['withholding_amount'])) {
                                $set('withholding_amount', $prefill['withholding_amount']);
                            }
                        })
                        ->required()
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('payment_no')->disabled()->dehydrated(false)->placeholder('Auto-generated'),
                    Forms\Components\Select::make('method')
                        ->options([
                            SupplierPayment::METHOD_BANK => 'Bank Transfer',
                            SupplierPayment::METHOD_CHEQUE => 'Cheque',
                            SupplierPayment::METHOD_CASH => 'Cash',
                        ])
                        ->default(SupplierPayment::METHOD_BANK)
                        ->required(),
                    Forms\Components\Select::make('bank_account_id')
                        ->label('Bank Account')
                        ->options(fn (): array => self::bankAccountOptions())
                        ->searchable()
                        ->nullable(),
                    Forms\Components\TextInput::make('transaction_ref')
                        ->label('Bank Tx / Cheque Ref')
                        ->maxLength(120),
                    Forms\Components\TextInput::make('amount_paid')->label('Payable (G - H)')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('withholding_amount')->label('WHT (H)')->disabled()->dehydrated(false),
                    Forms\Components\FileUpload::make('receipt_photo')
                        ->label('Receipt Picture')
                        ->disk('local')
                        ->directory('supplier-payments/receipts')
                        ->visibility('private')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                        ->maxSize(5120)
                        ->imagePreviewHeight('150')
                        ->columnSpanFull(),
                    Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
                ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('payment_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('invoice.supplier_invoice_no')->label('Invoice'),
                Tables\Columns\TextColumn::make('method')->badge(),
                Tables\Columns\TextColumn::make('transaction_ref')->label('Ref')->placeholder('—'),
                Tables\Columns\IconColumn::make('receipt_photo')
                    ->label('Receipt')
                    ->boolean()
                    ->getStateUsing(static fn (SupplierPayment $record): bool => filled($record->receipt_photo)),
                Tables\Columns\TextColumn::make('amount_paid')->label('Paid (ETB)'),
                Tables\Columns\TextColumn::make('withholding_amount')->label('WHT (ETB)'),
                Tables\Columns\TextColumn::make('status')->badge(),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(static function (SupplierPayment $record): bool {
                        $user = auth()->user();

                        return $record->status === SupplierPayment::STATUS_CREATED
                            && $user instanceof User
                            && $record->created_by !== $user->id
                            && app(AccessServiceContract::class)->can($user, 'purchasing.bottler_invoices.approve', $record->branch_id);
                    })
                    ->action(static function (SupplierPayment $record): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            app(SupplierPaymentServiceContract::class)->approve($record, $user);
                            Notification::make()->title("Payment {$record->payment_no} approved")->success()->send();
                        }
                    }),
                Tables\Actions\Action::make('mark_paid')
                    ->label('Mark Paid')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(static function (SupplierPayment $record): bool {
                        $user = auth()->user();

                        return $record->status === SupplierPayment::STATUS_APPROVED
                            && $user instanceof User
                            && app(AccessServiceContract::class)->can($user, 'purchasing.bottler_invoices.post', $record->branch_id);
                    })
                    ->action(static function (SupplierPayment $record): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            app(SupplierPaymentServiceContract::class)->markPaid($record, $user);
                            Notification::make()->title("Payment {$record->payment_no} posted to ledger")->success()->send();
                        }
                    }),
                Tables\Actions\EditAction::make()
                    ->visible(static fn (SupplierPayment $record): bool => $record->status === SupplierPayment::STATUS_CREATED),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSupplierPayments::route('/'),
            'create' => Pages\CreateSupplierPayment::route('/create'),
            'edit' => Pages\EditSupplierPayment::route('/{record}/edit'),
        ];
    }
}
