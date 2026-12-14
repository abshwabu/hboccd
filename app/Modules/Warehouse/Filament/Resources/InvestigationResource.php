<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Models\User;
use App\Modules\Warehouse\Contracts\BlindCountServiceContract;
use App\Modules\Warehouse\Filament\Resources\InvestigationResource\Pages;
use App\Modules\Warehouse\Models\Investigation;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

class InvestigationResource extends Resource
{
    protected static ?string $model = Investigation::class;

    protected static ?string $navigationIcon = 'heroicon-o-magnifying-glass-circle';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Variance Investigations';

    protected static ?int $navigationSort = 31;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('#')->sortable(),
                Tables\Columns\TextColumn::make('source_type')
                    ->label('Source')
                    ->formatStateUsing(static fn (string $state, Investigation $record): string => class_basename($state).' #'.$record->source_id),
                Tables\Columns\TextColumn::make('due_at')->dateTime('Y-m-d H:i')->sortable(),
                Tables\Columns\TextColumn::make('owner.name')->label('Owner')->placeholder('—'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        Investigation::STATUS_OPEN => 'warning',
                        Investigation::STATUS_IN_PROGRESS => 'info',
                        Investigation::STATUS_RESOLVED => 'success',
                        Investigation::STATUS_ESCALATED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('findings')->limit(50)->placeholder('—'),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\Action::make('resolve')
                    ->label('Resolve')
                    ->color('success')
                    ->visible(static fn (Investigation $record): bool => in_array($record->status, [Investigation::STATUS_OPEN, Investigation::STATUS_IN_PROGRESS], true))
                    ->form([
                        Forms\Components\Textarea::make('findings')
                            ->required()
                            ->rows(3),
                    ])
                    ->action(function (Investigation $record, array $data): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(BlindCountServiceContract::class)->resolveInvestigation($record, (string) $data['findings'], $user);
                            Notification::make()->title('Investigation resolved')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListInvestigations::route('/'),
        ];
    }
}
