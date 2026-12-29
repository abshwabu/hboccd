<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Models\User;
use App\Modules\Warehouse\Contracts\AdjustmentServiceContract;
use App\Modules\Warehouse\Filament\Resources\AdjustmentRequestResource\Pages;
use App\Modules\Warehouse\Models\AdjustmentRequest;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

class AdjustmentRequestResource extends Resource
{
    protected static ?string $model = AdjustmentRequest::class;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Stock Adjustments';

    protected static ?int $navigationSort = 32;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('request_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('reason')->searchable(),
                Tables\Columns\TextColumn::make('total_value')->label('Value (ETB)')->numeric(decimalPlaces: 2)->sortable(),
                Tables\Columns\IconColumn::make('requires_gm_approval')->boolean()->label('GM Req.'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        AdjustmentRequest::STATUS_REQUESTED => 'warning',
                        AdjustmentRequest::STATUS_APPROVED => 'info',
                        AdjustmentRequest::STATUS_POSTED => 'success',
                        AdjustmentRequest::STATUS_REJECTED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('requester.name')->label('Requester'),
                Tables\Columns\TextColumn::make('posted_at')->dateTime('Y-m-d H:i')->placeholder('—'),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\Action::make('approve')
                    ->label('Approve')
                    ->color('info')
                    ->visible(static fn (AdjustmentRequest $record): bool => $record->status === AdjustmentRequest::STATUS_REQUESTED)
                    ->action(function (AdjustmentRequest $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(AdjustmentServiceContract::class)->approve($record, $user);
                            Notification::make()->title("Adjustment {$record->request_no} approved")->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('post')
                    ->label('Post')
                    ->color('success')
                    ->visible(static fn (AdjustmentRequest $record): bool => $record->status === AdjustmentRequest::STATUS_APPROVED)
                    ->action(function (AdjustmentRequest $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(AdjustmentServiceContract::class)->post($record, $user);
                            Notification::make()->title("Adjustment {$record->request_no} posted")->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAdjustmentRequests::route('/'),
        ];
    }
}
