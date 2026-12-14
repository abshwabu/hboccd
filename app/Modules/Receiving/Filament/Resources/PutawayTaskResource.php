<?php

namespace App\Modules\Receiving\Filament\Resources;

use App\Models\User;
use App\Modules\Receiving\Contracts\PutawaySuggesterContract;
use App\Modules\Receiving\Filament\Resources\PutawayTaskResource\Pages;
use App\Modules\Receiving\Models\PutawayTask;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Throwable;

class PutawayTaskResource extends Resource
{
    protected static ?string $model = PutawayTask::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Putaway Tasks';

    protected static ?int $navigationSort = 14;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('goodsReceipt.grn_no')->label('GRN No')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('pallet_label_data.sku')->label('SKU'),
                Tables\Columns\TextColumn::make('pallet_label_data.batch_code')->label('Batch'),
                Tables\Columns\TextColumn::make('qty_cases')->label('Cases'),
                Tables\Columns\TextColumn::make('pallet_label_data.location_code')->label('Target Location'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => $state === PutawayTask::STATUS_COMPLETED ? 'success' : 'warning'),
                Tables\Columns\TextColumn::make('confirmed_at')->dateTime('Y-m-d H:i')->placeholder('—'),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\Action::make('confirm')
                    ->label('Confirm Putaway')
                    ->color('success')
                    ->visible(static fn (PutawayTask $record): bool => $record->status === PutawayTask::STATUS_PENDING)
                    ->form(static fn (PutawayTask $record): array => [
                        Forms\Components\Select::make('target_location_id')
                            ->label('Putaway Location')
                            ->options(static fn (): array => DB::table('locations')
                                ->where('branch_id', $record->branch_id)
                                ->where('status', 'active')
                                ->whereNull('archived_at')
                                ->pluck('code', 'id')
                                ->all())
                            ->default($record->suggested_location_id)
                            ->required(),
                        Forms\Components\TextInput::make('override_reason')
                            ->label('Override Reason (required if changed)')
                            ->maxLength(255),
                    ])
                    ->action(function (PutawayTask $record, array $data): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        try {
                            app(PutawaySuggesterContract::class)->confirmPutaway(
                                $record,
                                (int) $data['target_location_id'],
                                isset($data['override_reason']) ? (string) $data['override_reason'] : null,
                                $user,
                            );
                            Notification::make()->title('Putaway confirmed')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPutawayTasks::route('/'),
        ];
    }
}
