<?php

namespace App\Modules\Receiving\Filament\Resources;

use App\Models\User;
use App\Modules\Receiving\Contracts\GrnPostingServiceContract;
use App\Modules\Receiving\Filament\Resources\GoodsReceiptResource\Pages;
use App\Modules\Receiving\Models\GoodsReceipt;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

class GoodsReceiptResource extends Resource
{
    protected static ?string $model = GoodsReceipt::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Goods Receipts (GRN)';

    protected static ?int $navigationSort = 13;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('GRN Header')->schema([
                Infolists\Components\TextEntry::make('grn_no')->label('GRN No'),
                Infolists\Components\TextEntry::make('status')->badge(),
                Infolists\Components\TextEntry::make('received_at')->dateTime('Y-m-d H:i'),
                Infolists\Components\IconEntry::make('is_unordered')->boolean()->label('Unordered'),
                Infolists\Components\IconEntry::make('requires_supervisor_signoff')->boolean()->label('Supervisor Sign-Off Required'),
                Infolists\Components\TextEntry::make('storekeeper.name')->label('Storekeeper'),
            ])->columns(3),
            Infolists\Components\Section::make('Counted Lines')->schema([
                Infolists\Components\RepeatableEntry::make('lines')
                    ->schema([
                        Infolists\Components\TextEntry::make('product_id')->label('SKU ID'),
                        Infolists\Components\TextEntry::make('ordered_qty')
                            ->label('Ordered')
                            ->visible(static fn (GoodsReceipt $record): bool => $record->status !== GoodsReceipt::STATUS_DRAFT),
                        Infolists\Components\TextEntry::make('delivery_note_qty')
                            ->label('On Delivery Note')
                            ->visible(static fn (GoodsReceipt $record): bool => $record->status !== GoodsReceipt::STATUS_DRAFT),
                        Infolists\Components\TextEntry::make('counted_qty')->label('Received (Counted)')->placeholder('Pending'),
                        Infolists\Components\TextEntry::make('accepted_qty')->label('Accepted'),
                        Infolists\Components\TextEntry::make('damaged_qty')->label('Damaged'),
                        Infolists\Components\TextEntry::make('decision')->badge(),
                        Infolists\Components\IconEntry::make('shelf_life_flagged')->boolean()->label('Shelf-Life Flag'),
                    ])
                    ->columns(4),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('grn_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('received_at')->dateTime('Y-m-d H:i')->sortable(),
                Tables\Columns\TextColumn::make('gateLog.truck_plate')->label('Truck Plate')->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        GoodsReceipt::STATUS_DRAFT => 'gray',
                        GoodsReceipt::STATUS_COUNTED => 'warning',
                        GoodsReceipt::STATUS_COMPARED => 'info',
                        GoodsReceipt::STATUS_SIGNED => 'primary',
                        GoodsReceipt::STATUS_POSTED => 'success',
                        default => 'gray',
                    }),
                Tables\Columns\IconColumn::make('is_unordered')->boolean()->label('Unordered'),
                Tables\Columns\IconColumn::make('requires_supervisor_signoff')->boolean()->label('Sup. Sign-Off'),
                Tables\Columns\TextColumn::make('storekeeper.name')->label('Storekeeper'),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\Action::make('post')
                    ->label('Post GRN')
                    ->color('success')
                    ->visible(static fn (GoodsReceipt $record): bool => in_array($record->status, [GoodsReceipt::STATUS_COMPARED, GoodsReceipt::STATUS_SIGNED], true))
                    ->action(function (GoodsReceipt $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(GrnPostingServiceContract::class)->post($record, $user);
                            Notification::make()->title("GRN {$record->grn_no} posted to stock")->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGoodsReceipts::route('/'),
            'view' => Pages\ViewGoodsReceipt::route('/{record}'),
        ];
    }
}
