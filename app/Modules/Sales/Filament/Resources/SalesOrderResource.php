<?php

namespace App\Modules\Sales\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Sales\Contracts\DepotSalesServiceContract;
use App\Modules\Sales\Filament\Resources\SalesOrderResource\Pages\ListSalesOrders;
use App\Modules\Sales\Models\SalesOrder;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SalesOrderResource extends Resource
{
    protected static ?string $model = SalesOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Order Desk';

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'sales.orders.view');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order_no')->label('Order #')->searchable()->sortable(),
                TextColumn::make('walk_in_name')->label('Customer / Walk-in')
                    ->formatStateUsing(fn (?string $state, SalesOrder $record): string => $record->customer_id !== null
                        ? "Account #{$record->customer_id}"
                        : ($state ?: ($record->walk_in_id_number ?? 'Walk-in')))
                    ->searchable(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('goods_incl_vat')->label('Goods (incl. VAT)')->money('ETB'),
                TextColumn::make('paid_at')->label('Paid At')->dateTime()->placeholder('—'),
                TextColumn::make('price_dispute_note')->label('Price Dispute')->limit(30)->placeholder('—'),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(array_combine(SalesOrder::STATUSES, SalesOrder::STATUSES)),
            ])
            ->actions([
                Action::make('createInvoice')
                    ->label('Invoice')
                    ->icon('heroicon-o-document-text')
                    ->visible(fn (SalesOrder $record): bool => $record->status === SalesOrder::STATUS_RESERVED)
                    ->form([
                        TextInput::make('fs_number')
                            ->label('FS Number')
                            ->helperText('Optional — not required for van sales.')
                            ->maxLength(60),
                        TextInput::make('empties_credit_etb')->label('Empties Credit (ETB)')->numeric()->default('0.00')->required(),
                    ])
                    ->action(function (SalesOrder $record, array $data): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        $inv = app(DepotSalesServiceContract::class)->createInvoice(
                            order: $record,
                            fsNumber: isset($data['fs_number']) ? (string) $data['fs_number'] : null,
                            emptiesCreditEtb: (string) ($data['empties_credit_etb'] ?? '0.00'),
                            clerk: $user,
                        );

                        Notification::make()
                            ->title("Invoice {$inv->invoice_no} created")
                            ->body("Net Due: {$inv->net_due} ETB")
                            ->success()
                            ->send();
                    }),
                Action::make('priceDispute')
                    ->label('Price Dispute')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->form([
                        Textarea::make('note')->label('Dispute Note for Sales Manager')->required(),
                    ])
                    ->action(function (SalesOrder $record, array $data): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        app(DepotSalesServiceContract::class)->recordPriceDispute($record, (string) $data['note'], $user);

                        Notification::make()->title('Price dispute recorded for Sales Manager')->warning()->send();
                    }),
                Action::make('release')
                    ->label('Release')
                    ->icon('heroicon-o-truck')
                    ->visible(fn (SalesOrder $record): bool => in_array($record->status, [SalesOrder::STATUS_PAID, SalesOrder::STATUS_VERIFIED, SalesOrder::STATUS_LOADED], true))
                    ->form([
                        TextInput::make('collector_name')->label('Collector Name')->required(),
                        TextInput::make('collector_id_number')->label('Collector ID Number')->required(),
                        Checkbox::make('id_checked')->label('Collector ID Physically Checked')->required(),
                        TextInput::make('vehicle_plate')->label('Vehicle Plate'),
                    ])
                    ->action(function (SalesOrder $record, array $data): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        $res = app(DepotSalesServiceContract::class)->releaseOrder($record, [
                            'collector_name' => (string) $data['collector_name'],
                            'collector_id_number' => (string) $data['collector_id_number'],
                            'id_checked' => (bool) $data['id_checked'],
                            'vehicle_plate' => isset($data['vehicle_plate']) ? (string) $data['vehicle_plate'] : null,
                        ], $user);

                        Notification::make()
                            ->title("Released — Gate Pass {$res['gate_pass']->pass_no}")
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesOrders::route('/'),
        ];
    }
}
