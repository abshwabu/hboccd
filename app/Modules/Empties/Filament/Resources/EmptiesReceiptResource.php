<?php

namespace App\Modules\Empties\Filament\Resources;

use App\Models\User;
use App\Modules\Empties\Contracts\EmptiesReceiptServiceContract;
use App\Modules\Empties\Filament\Resources\EmptiesReceiptResource\Pages;
use App\Modules\Empties\Models\EmptiesReceipt;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

class EmptiesReceiptResource extends Resource
{
    protected static ?string $model = EmptiesReceipt::class;

    protected static ?string $navigationIcon = 'heroicon-o-receipt-refund';

    protected static ?string $navigationGroup = 'Empties';

    protected static ?string $navigationLabel = 'Empties Receipts';

    protected static ?int $navigationSort = 11;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('receipt_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('received_at')->dateTime('Y-m-d H:i')->sortable(),
                Tables\Columns\TextColumn::make('reference_type')->badge(),
                Tables\Columns\TextColumn::make('party_type')->badge(),
                Tables\Columns\TextColumn::make('total_credit_etb')->label('Credit (ETB)')->numeric(decimalPlaces: 2)->sortable(),
                Tables\Columns\TextColumn::make('balance_before.total_value_etb')->label('Owed Before')->placeholder('—'),
                Tables\Columns\TextColumn::make('balance_after.total_value_etb')->label('Owed Now')->placeholder('—'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        EmptiesReceipt::STATUS_DRAFT => 'gray',
                        EmptiesReceipt::STATUS_COUNTED => 'warning',
                        EmptiesReceipt::STATUS_POSTED => 'success',
                        default => 'gray',
                    }),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\Action::make('post')
                    ->label('Post Receipt')
                    ->color('success')
                    ->visible(static fn (EmptiesReceipt $record): bool => $record->status === EmptiesReceipt::STATUS_COUNTED)
                    ->action(function (EmptiesReceipt $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(EmptiesReceiptServiceContract::class)->post($record, $user);
                            Notification::make()->title("Empties receipt {$record->receipt_no} posted")->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmptiesReceipts::route('/'),
        ];
    }
}
