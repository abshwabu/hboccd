<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Models\User;
use App\Modules\Warehouse\Contracts\QuarantineAndRecallServiceContract;
use App\Modules\Warehouse\Filament\Resources\QuarantineCaseResource\Pages;
use App\Modules\Warehouse\Models\QuarantineCase;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Throwable;

class QuarantineCaseResource extends Resource
{
    protected static ?string $model = QuarantineCase::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Quarantine Cases';

    protected static ?int $navigationSort = 33;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('case_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('source')->badge(),
                Tables\Columns\TextColumn::make('batch.batch_code')->label('Batch')->searchable(),
                Tables\Columns\TextColumn::make('qty_units')->label('Units'),
                Tables\Columns\TextColumn::make('status')->badge(),
                Tables\Columns\TextColumn::make('decision')->badge()->placeholder('Pending'),
                Tables\Columns\TextColumn::make('decidedBy.name')->label('Decided By')->placeholder('—'),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\Action::make('decide')
                    ->label('Decide')
                    ->color('warning')
                    ->visible(static fn (QuarantineCase $record): bool => $record->status === QuarantineCase::STATUS_OPEN)
                    ->form([
                        Forms\Components\Select::make('decision')
                            ->options([
                                QuarantineCase::DECISION_RESTOCK => 'Restock to Available',
                                QuarantineCase::DECISION_CLAIM => 'Raise Supplier Claim',
                                QuarantineCase::DECISION_DESTROY => 'Open Destruction Certificate',
                            ])
                            ->required(),
                        Forms\Components\Textarea::make('notes')->rows(2),
                    ])
                    ->action(function (QuarantineCase $record, array $data): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(QuarantineAndRecallServiceContract::class)->decideQuarantineCase(
                                $record,
                                (string) $data['decision'],
                                $user,
                                isset($data['notes']) ? (string) $data['notes'] : null,
                            );
                            Notification::make()->title("Quarantine case {$record->case_no} decided")->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListQuarantineCases::route('/'),
        ];
    }
}
