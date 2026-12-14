<?php

namespace App\Modules\Purchasing\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource\Pages;
use App\Modules\Purchasing\Models\SupplierInvoice;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class SupplierInvoiceResource extends Resource
{
    protected static ?string $model = SupplierInvoice::class;

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?int $navigationSort = 20;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Bottler Invoice Header')
                ->schema([
                    Forms\Components\TextInput::make('invoice_no')
                        ->label('Internal Ref')
                        ->disabled()
                        ->dehydrated(false)
                        ->placeholder('Auto-generated'),
                    Forms\Components\Select::make('supplier_id')
                        ->label('Supplier')
                        ->options(fn (): array => PurchaseOrderResource::supplierOptions())
                        ->required(),
                    Forms\Components\Select::make('po_id')
                        ->label('Purchase Order')
                        ->relationship('purchaseOrder', 'po_no')
                        ->searchable()
                        ->preload()
                        ->nullable(),
                    Forms\Components\DatePicker::make('invoice_date')
                        ->default(now()->toDateString())
                        ->required(),
                    Forms\Components\TextInput::make('supplier_invoice_no')
                        ->label('Bottler Invoice No')
                        ->required()
                        ->maxLength(100),
                    Forms\Components\TextInput::make('delivery_note_no')->maxLength(100),
                    Forms\Components\TextInput::make('load_number')->maxLength(80),
                    Forms\Components\TextInput::make('withholding_invoice_no')->maxLength(100),
                    Forms\Components\Select::make('payment_method')
                        ->options([
                            'bank' => 'Bank Transfer',
                            'cheque' => 'Cheque',
                            'prepaid' => 'Prepaid',
                            'credit' => 'Credit',
                        ])
                        ->default('bank')
                        ->required(),
                ])
                ->columns(3),

            Forms\Components\Section::make('Invoice Lines (Bottler-Typed Line Totals)')
                ->schema([
                    Forms\Components\Repeater::make('lines')
                        ->relationship('lines')
                        ->schema([
                            Forms\Components\Select::make('product_id')
                                ->label('Product')
                                ->options(fn (): array => PurchaseOrderResource::productOptions())
                                ->searchable()
                                ->required(),
                            Forms\Components\TextInput::make('qty_cases')
                                ->label('Qty (Cases)')
                                ->integer()
                                ->minValue(1)
                                ->required(),
                            Forms\Components\TextInput::make('bottler_line_total')
                                ->label('Bottler Line Total (ETB)')
                                ->numeric()
                                ->nullable(),
                            Forms\Components\TextInput::make('recomputed_line_total')
                                ->label('System Recomputed')
                                ->disabled()
                                ->dehydrated(false),
                            Forms\Components\TextInput::make('line_total_difference')
                                ->label('Line Diff')
                                ->disabled()
                                ->dehydrated(false),
                        ])
                        ->columns(3)
                        ->defaultItems(1),
                ]),

            Forms\Components\Section::make('Computed Tax Breakdown (A–I)')
                ->schema([
                    Forms\Components\TextInput::make('total_a')->label('A (Goods Value)')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('total_b')->label('B (25% Soft Drink Excise)')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('total_c')->label('C (10% Water Excise)')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('total_d')->label('D (Service Charge)')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('total_e')->label('E (Subtotal Ex-VAT)')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('total_f')->label('F (15% VAT)')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('total_g')->label('G (Gross Incl. VAT)')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('total_h')->label('H (3% WHT)')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('total_i')->label('I (Net Payable = G - H)')->disabled()->dehydrated(false),
                    Forms\Components\TextInput::make('max_difference_amount')->label('Max Difference')->disabled()->dehydrated(false),
                ])
                ->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('invoice_no')->label('Ref')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('supplier_invoice_no')->label('Bottler Inv No')->searchable(),
                Tables\Columns\TextColumn::make('invoice_date')->date()->sortable(),
                Tables\Columns\TextColumn::make('total_g')->label('Gross G (ETB)'),
                Tables\Columns\TextColumn::make('total_h')->label('WHT H (ETB)'),
                Tables\Columns\TextColumn::make('total_i')->label('Payable I (ETB)')->sortable(),
                Tables\Columns\TextColumn::make('max_difference_amount')
                    ->label('Max Diff')
                    ->badge()
                    ->color(static fn (SupplierInvoice $record): string => $record->requires_difference_ack ? 'warning' : 'success'),
                Tables\Columns\TextColumn::make('status')->badge(),
            ])
            ->actions([
                Tables\Actions\Action::make('acknowledge_diff')
                    ->label('Acknowledge Diff')
                    ->color('warning')
                    ->visible(static fn (SupplierInvoice $record): bool => $record->hasUnacknowledgedDifference())
                    ->form([
                        Forms\Components\Textarea::make('reason')->required()->maxLength(500),
                    ])
                    ->action(static function (SupplierInvoice $record, array $data): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            app(SupplierInvoiceServiceContract::class)->acknowledgeDifference($record, (string) $data['reason'], $user);
                            Notification::make()->title('Difference acknowledged')->success()->send();
                        }
                    }),
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(static function (SupplierInvoice $record): bool {
                        $user = auth()->user();

                        return in_array($record->status, [SupplierInvoice::STATUS_REGISTERED, SupplierInvoice::STATUS_MATCHED], true)
                            && ! $record->hasUnacknowledgedDifference()
                            && $user instanceof User
                            && app(AccessServiceContract::class)->can($user, 'purchasing.bottler_invoices.approve', $record->branch_id);
                    })
                    ->action(static function (SupplierInvoice $record): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            app(SupplierInvoiceServiceContract::class)->approve($record, $user);
                            Notification::make()->title("Invoice {$record->supplier_invoice_no} approved")->success()->send();
                        }
                    }),
                Tables\Actions\EditAction::make(),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSupplierInvoices::route('/'),
            'create' => Pages\CreateSupplierInvoice::route('/create'),
            'edit' => Pages\EditSupplierInvoice::route('/{record}/edit'),
        ];
    }
}
