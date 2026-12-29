<?php

namespace App\Modules\Purchasing\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Purchasing\Contracts\SupplierInvoiceServiceContract;
use App\Modules\Purchasing\Filament\Resources\SupplierInvoiceResource\Pages;
use App\Modules\Purchasing\Models\SupplierInvoice;
use App\Support\Rounding;
use Brick\Math\BigDecimal;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

class SupplierInvoiceResource extends Resource
{
    protected static ?string $model = SupplierInvoice::class;

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?int $navigationSort = 20;

    /**
     * Build pre-filled Supplier Invoice form data from a PO and/or Gate Log
     * so Finance never has to re-type supplier, load number, or product lines.
     *
     * @return array<string, mixed>
     */
    public static function prefillDataFromSource(?int $poId, ?int $gateLogId = null): array
    {
        $gateLog = $gateLogId !== null && $gateLogId > 0
            ? DB::table('gate_logs')->where('id', $gateLogId)->first(['id', 'po_id', 'load_number'])
            : null;

        if (($poId === null || $poId <= 0) && $gateLog !== null && is_numeric($gateLog->po_id)) {
            $poId = (int) $gateLog->po_id;
        }

        $data = [
            'invoice_date' => now()->toDateString(),
            'payment_method' => 'bank',
        ];

        if ($gateLog !== null && is_string($gateLog->load_number) && trim($gateLog->load_number) !== '') {
            $data['load_number'] = trim($gateLog->load_number);
        }

        $po = $poId !== null && $poId > 0
            ? DB::table('purchase_orders')
                ->where('id', $poId)
                ->first(['id', 'supplier_id', 'load_number', 'fiscal_invoice_no'])
            : null;

        if ($po !== null) {
            $data['po_id'] = (int) $po->id;
            $data['supplier_id'] = (int) $po->supplier_id;

            if (! isset($data['load_number']) && is_string($po->load_number) && trim($po->load_number) !== '') {
                $data['load_number'] = trim($po->load_number);
            }

            if (is_string($po->fiscal_invoice_no) && trim($po->fiscal_invoice_no) !== '') {
                $data['supplier_invoice_no'] = trim($po->fiscal_invoice_no);
            }
        }

        // Price lookup map from PO lines (when available)
        $poUnitPrices = $po !== null
            ? DB::table('purchase_order_lines')
                ->where('purchase_order_id', (int) $po->id)
                ->pluck('unit_price', 'product_id')
                ->all()
            : [];

        $lines = [];

        // 1. Prefer GRN lines linked to the Gate Log (if offloading/counting has occurred)
        if ($gateLog !== null) {
            $grn = DB::table('goods_receipts')
                ->where('gate_log_id', (int) $gateLog->id)
                ->orderByDesc('id')
                ->first(['id', 'supplier_id']);

            if ($grn !== null) {
                if (! isset($data['supplier_id']) && is_numeric($grn->supplier_id)) {
                    $data['supplier_id'] = (int) $grn->supplier_id;
                }

                $grnLines = DB::table('goods_receipt_lines')
                    ->where('goods_receipt_id', (int) $grn->id)
                    ->orderBy('id')
                    ->get(['product_id', 'accepted_qty', 'counted_qty', 'ordered_qty']);

                foreach ($grnLines as $line) {
                    $qty = (int) ($line->accepted_qty ?: ($line->counted_qty ?: $line->ordered_qty));
                    if ($qty <= 0) {
                        continue;
                    }
                    $unitPrice = BigDecimal::of((string) ($poUnitPrices[$line->product_id] ?? '0'));
                    $lineTotal = $unitPrice->isPositive()
                        ? (string) Rounding::money($unitPrice->multipliedBy($qty))
                        : null;

                    $lines[] = [
                        'product_id' => (int) $line->product_id,
                        'qty_cases' => $qty,
                        'bottler_line_total' => $lineTotal,
                    ];
                }
            }
        }

        // 2. Fall back to Purchase Order lines when no GRN lines exist yet
        if ($lines === [] && $po !== null) {
            $poLines = DB::table('purchase_order_lines')
                ->where('purchase_order_id', (int) $po->id)
                ->orderBy('id')
                ->get(['product_id', 'qty_cases', 'unit_price']);

            foreach ($poLines as $line) {
                $qty = max(1, (int) $line->qty_cases);
                $unitPrice = BigDecimal::of((string) ($line->unit_price ?? '0'));
                $lineTotal = $unitPrice->isPositive()
                    ? (string) Rounding::money($unitPrice->multipliedBy($qty))
                    : null;

                $lines[] = [
                    'product_id' => (int) $line->product_id,
                    'qty_cases' => $qty,
                    'bottler_line_total' => $lineTotal,
                ];
            }
        }

        if ($lines !== []) {
            $data['lines'] = $lines;
        }

        return $data;
    }

    /**
     * Convert a list of line arrays into Filament Repeater UUID-keyed state.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, array<string, mixed>>
     */
    public static function keyLinesForRepeater(array $lines): array
    {
        $keyed = [];
        foreach ($lines as $line) {
            $keyed[(string) Str::uuid()] = $line;
        }

        return $keyed;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Bottler Invoice Header')
                ->description('Select a Purchase Order (or arrive from a Gate Log notification) to auto-fill Supplier, Load Number, and product lines. Only enter the Bottler Invoice No and any paper adjustments.')
                ->schema([
                    Forms\Components\Select::make('po_id')
                        ->label('Purchase Order')
                        ->relationship('purchaseOrder', 'po_no')
                        ->searchable()
                        ->preload()
                        ->live()
                        ->afterStateUpdated(static function (?string $state, Set $set): void {
                            if ($state === null || $state === '') {
                                return;
                            }
                            $prefill = self::prefillDataFromSource((int) $state);
                            if (isset($prefill['supplier_id'])) {
                                $set('supplier_id', $prefill['supplier_id']);
                            }
                            if (isset($prefill['load_number'])) {
                                $set('load_number', $prefill['load_number']);
                            }
                            if (isset($prefill['supplier_invoice_no'])) {
                                $set('supplier_invoice_no', $prefill['supplier_invoice_no']);
                            }
                            if (isset($prefill['lines']) && is_array($prefill['lines'])) {
                                $set('lines', self::keyLinesForRepeater($prefill['lines']));
                            }
                        })
                        ->nullable(),
                    Forms\Components\Select::make('supplier_id')
                        ->label('Supplier')
                        ->options(fn (): array => PurchaseOrderResource::supplierOptions())
                        ->required(),
                    Forms\Components\TextInput::make('invoice_no')
                        ->label('Internal Ref')
                        ->disabled()
                        ->dehydrated(false)
                        ->placeholder('Auto-generated'),
                    Forms\Components\TextInput::make('supplier_invoice_no')
                        ->label('Bottler Invoice No')
                        ->required()
                        ->maxLength(100)
                        ->unique(
                            table: 'supplier_invoices',
                            column: 'supplier_invoice_no',
                            ignoreRecord: true,
                            modifyRuleUsing: static function (Unique $rule, Get $get): Unique {
                                $branchId = app(BranchContextContract::class)->currentBranchId();
                                $supplierId = $get('supplier_id');

                                return $rule
                                    ->when($branchId !== null, static fn (Unique $r): Unique => $r->where('branch_id', $branchId))
                                    ->when(is_numeric($supplierId), static fn (Unique $r): Unique => $r->where('supplier_id', (int) $supplierId));
                            },
                        ),
                    Forms\Components\DatePicker::make('invoice_date')
                        ->default(now()->toDateString())
                        ->required(),
                    Forms\Components\TextInput::make('load_number')
                        ->label('Load Number')
                        ->maxLength(80),
                    Forms\Components\TextInput::make('delivery_note_no')->maxLength(100),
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
                Tables\Columns\TextColumn::make('total_g')->label('Gross G (ETB)')->numeric(decimalPlaces: 2),
                Tables\Columns\TextColumn::make('total_h')->label('WHT H (ETB)')->numeric(decimalPlaces: 2),
                Tables\Columns\TextColumn::make('total_i')->label('Payable I (ETB)')->numeric(decimalPlaces: 2)->sortable(),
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
                Tables\Actions\Action::make('create_payment')
                    ->label('Create Payment')
                    ->icon('heroicon-o-banknotes')
                    ->color('primary')
                    ->visible(static fn (SupplierInvoice $record): bool => $record->status === SupplierInvoice::STATUS_APPROVED)
                    ->url(static fn (SupplierInvoice $record): string => url('/admin/supplier-payments/create').'?'.http_build_query(['supplier_invoice_id' => $record->id])),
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
