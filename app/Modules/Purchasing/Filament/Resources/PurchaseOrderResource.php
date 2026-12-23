<?php

namespace App\Modules\Purchasing\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Purchasing\Contracts\PurchaseOrderServiceContract;
use App\Modules\Purchasing\Filament\Resources\PurchaseOrderResource\Pages;
use App\Modules\Purchasing\Models\PurchaseOrder;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class PurchaseOrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 10;

    /**
     * @return array<int, string>
     */
    public static function supplierOptions(): array
    {
        /** @var array<int, string> $options */
        $options = DB::table('suppliers')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public static function plantOptions(): array
    {
        /** @var array<int, string> $options */
        $options = DB::table('supplier_plants')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public static function zoneOptions(): array
    {
        /** @var array<int, string> $options */
        $options = DB::table('zones')->where('is_active', true)->orderBy('code')->pluck('name', 'id')->all();

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public static function productOptions(): array
    {
        /** @var array<int, string> $options */
        $options = DB::table('products')
            ->where('status', 'active')
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(static fn (object $row): array => [(int) $row->id => "{$row->code} — {$row->name}"])
            ->all();

        return $options;
    }

    /**
     * @return array<int, string>
     */
    public static function returnableOptions(): array
    {
        /** @var array<int, string> $options */
        $options = DB::table('returnable_items')->orderBy('code')->pluck('name', 'id')->all();

        return $options;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Purchase Order Header')
                ->schema([
                    Forms\Components\TextInput::make('po_no')
                        ->label('PO Number')
                        ->disabled()
                        ->dehydrated(false)
                        ->placeholder('Auto-generated'),
                    Forms\Components\Select::make('supplier_id')
                        ->label('Supplier')
                        ->options(fn (): array => self::supplierOptions())
                        ->required(),
                    Forms\Components\Select::make('plant_id')
                        ->label('Bottling Plant')
                        ->options(fn (): array => self::plantOptions())
                        ->nullable(),
                    Forms\Components\DatePicker::make('order_date')
                        ->default(now()->toDateString())
                        ->required(),
                    Forms\Components\DatePicker::make('expected_date')
                        ->label('Expected Arrival'),
                    Forms\Components\Select::make('delivery_zone_id')
                        ->label('Delivery Zone')
                        ->options(fn (): array => self::zoneOptions())
                        ->nullable(),
                    Forms\Components\TextInput::make('load_number')->maxLength(80),
                    Forms\Components\TextInput::make('fiscal_invoice_no')->maxLength(80),
                    Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
                ])
                ->columns(2),

            Forms\Components\Section::make('Order Lines')
                ->schema([
                    Forms\Components\Repeater::make('lines')
                        ->relationship('lines')
                        ->schema([
                            Forms\Components\Select::make('product_id')
                                ->label('Product')
                                ->options(fn (): array => self::productOptions())
                                ->searchable()
                                ->required(),
                            Forms\Components\TextInput::make('qty_cases')
                                ->label('Qty (Cases)')
                                ->integer()
                                ->minValue(1)
                                ->required(),
                            Forms\Components\TextInput::make('unit_price')
                                ->label('Unit Price (4dp)')
                                ->disabled()
                                ->dehydrated(false)
                                ->helperText('Derived from approved Module 02 price components.'),
                            Forms\Components\TextInput::make('remarks')
                                ->maxLength(255),
                        ])
                        ->columns(2)
                        ->defaultItems(1),
                ]),

            Forms\Components\Section::make('Empties to Return')
                ->schema([
                    Forms\Components\Repeater::make('empties')
                        ->relationship('empties')
                        ->schema([
                            Forms\Components\Select::make('empty_case_product_id')
                                ->label('Empty Case SKU')
                                ->options(fn (): array => self::productOptions())
                                ->searchable()
                                ->nullable(),
                            Forms\Components\Select::make('returnable_item_id')
                                ->label('Returnable Item')
                                ->options(fn (): array => self::returnableOptions())
                                ->searchable()
                                ->nullable(),
                            Forms\Components\TextInput::make('qty')
                                ->integer()
                                ->minValue(1)
                                ->required(),
                            Forms\Components\TextInput::make('remarks')->maxLength(255),
                        ])
                        ->columns(2)
                        ->defaultItems(0),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('po_no')->label('PO No')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('order_date')->date()->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        PurchaseOrder::STATUS_APPROVED, PurchaseOrder::STATUS_CONFIRMED, PurchaseOrder::STATUS_RECEIVED => 'success',
                        PurchaseOrder::STATUS_CHECKED, PurchaseOrder::STATUS_SENT, PurchaseOrder::STATUS_PARTLY_RECEIVED => 'warning',
                        PurchaseOrder::STATUS_CANCELLED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('total_ex_vat')->label('Ex VAT (ETB)'),
                Tables\Columns\TextColumn::make('total_incl_vat')->label('Incl VAT (ETB)'),
                Tables\Columns\IconColumn::make('requires_gm_approval')->label('GM Req')->boolean(),
                Tables\Columns\TextColumn::make('confirmed_delivery_date')->date()->placeholder('—'),
            ])
            ->actions([
                Tables\Actions\Action::make('check')
                    ->label('Check')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(static function (PurchaseOrder $record): bool {
                        $user = auth()->user();

                        return $record->status === PurchaseOrder::STATUS_DRAFT
                            && $user instanceof User
                            && $record->prepared_by !== $user->id
                            && app(AccessServiceContract::class)->can($user, 'purchasing.purchase_orders.edit', $record->branch_id);
                    })
                    ->action(static function (PurchaseOrder $record): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            app(PurchaseOrderServiceContract::class)->check($record, $user);
                            Notification::make()->title("PO {$record->po_no} checked")->success()->send();
                        }
                    }),
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(static function (PurchaseOrder $record): bool {
                        $user = auth()->user();

                        return $record->status === PurchaseOrder::STATUS_CHECKED
                            && $user instanceof User
                            && $record->prepared_by !== $user->id
                            && $record->checked_by !== $user->id
                            && app(AccessServiceContract::class)->can($user, 'purchasing.purchase_orders.approve', $record->branch_id);
                    })
                    ->action(static function (PurchaseOrder $record): void {
                        $user = auth()->user();
                        if ($user instanceof User) {
                            app(PurchaseOrderServiceContract::class)->approve($record, $user);
                            Notification::make()->title("PO {$record->po_no} approved")->success()->send();
                        }
                    }),
                Tables\Actions\Action::make('record_gate_arrival')
                    ->label('Record Gate Arrival')
                    ->icon('heroicon-o-truck')
                    ->color('info')
                    ->visible(static fn (PurchaseOrder $record): bool => in_array($record->status, [
                        PurchaseOrder::STATUS_APPROVED,
                        PurchaseOrder::STATUS_SENT,
                        PurchaseOrder::STATUS_CONFIRMED,
                        PurchaseOrder::STATUS_PARTLY_RECEIVED,
                    ], true))
                    ->url(static fn (PurchaseOrder $record): string => url('/admin/gate-logs/create').'?'.http_build_query(['po_id' => $record->id])),
                Tables\Actions\Action::make('create_supplier_invoice')
                    ->label('Create Invoice')
                    ->icon('heroicon-o-document-currency-dollar')
                    ->color('primary')
                    ->visible(static fn (PurchaseOrder $record): bool => in_array($record->status, [
                        PurchaseOrder::STATUS_APPROVED,
                        PurchaseOrder::STATUS_SENT,
                        PurchaseOrder::STATUS_CONFIRMED,
                        PurchaseOrder::STATUS_PARTLY_RECEIVED,
                        PurchaseOrder::STATUS_RECEIVED,
                    ], true))
                    ->url(static fn (PurchaseOrder $record): string => url('/admin/supplier-invoices/create').'?'.http_build_query(['po_id' => $record->id])),
                Tables\Actions\EditAction::make()
                    ->visible(static fn (PurchaseOrder $record): bool => $record->status === PurchaseOrder::STATUS_DRAFT),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchaseOrders::route('/'),
            'create' => Pages\CreatePurchaseOrder::route('/create'),
            'edit' => Pages\EditPurchaseOrder::route('/{record}/edit'),
        ];
    }
}
