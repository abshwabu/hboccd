<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Warehouse\Contracts\StockTransferServiceContract;
use App\Modules\Warehouse\Filament\Resources\StockTransferResource\Pages;
use App\Modules\Warehouse\Models\Batch;
use App\Modules\Warehouse\Models\Location;
use App\Modules\Warehouse\Models\StockTransfer;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class StockTransferResource extends Resource
{
    protected static ?string $model = StockTransfer::class;

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?int $navigationSort = 40;

    /**
     * @return array<int, string>
     */
    public static function locationOptions(): array
    {
        /** @var array<int, string> $options */
        $options = Location::withoutGlobalScopes()
            ->orderBy('branch_id')
            ->orderBy('code')
            ->get(['id', 'branch_id', 'code'])
            ->mapWithKeys(static fn (Location $loc): array => [$loc->id => "B{$loc->branch_id} / {$loc->code}"])
            ->all();

        return $options;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Transfer Header')
                ->schema([
                    Forms\Components\TextInput::make('transfer_no')
                        ->disabled()
                        ->dehydrated(false)
                        ->placeholder('Auto-generated'),
                    Forms\Components\Select::make('type')
                        ->options([
                            StockTransfer::TYPE_LOCATION => 'Location Transfer',
                            StockTransfer::TYPE_BRANCH => 'Inter-Branch Transfer',
                            StockTransfer::TYPE_VAN_TOPUP => 'Van Top-Up',
                            StockTransfer::TYPE_VAN_RETURN => 'Van Return',
                        ])
                        ->default(StockTransfer::TYPE_LOCATION)
                        ->required(),
                    Forms\Components\Select::make('from_location_id')
                        ->label('From Location')
                        ->options(fn (): array => self::locationOptions())
                        ->searchable()
                        ->required(),
                    Forms\Components\Select::make('to_location_id')
                        ->label('To Location')
                        ->options(fn (): array => self::locationOptions())
                        ->searchable()
                        ->required(),
                    Forms\Components\Textarea::make('notes')
                        ->rows(2)
                        ->columnSpanFull(),
                ])
                ->columns(2),
            Forms\Components\Section::make('Lines')
                ->schema([
                    Forms\Components\Repeater::make('lines')
                        ->relationship('lines')
                        ->schema([
                            Forms\Components\Select::make('product_id')
                                ->label('Product')
                                ->options(fn (): array => BatchResource::productOptions())
                                ->searchable()
                                ->required(),
                            Forms\Components\Select::make('batch_id')
                                ->label('Batch')
                                ->options(fn (): array => Batch::query()->orderBy('expiry_date')->pluck('batch_code', 'id')->all())
                                ->searchable()
                                ->required(),
                            Forms\Components\TextInput::make('qty_units')
                                ->label('Qty (Base Units)')
                                ->integer()
                                ->minValue(1)
                                ->required(),
                        ])
                        ->columns(3)
                        ->defaultItems(1),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('transfer_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('type')->badge(),
                Tables\Columns\TextColumn::make('fromLocation.code')->label('From'),
                Tables\Columns\TextColumn::make('toLocation.code')->label('To'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        StockTransfer::STATUS_RECEIVED => 'success',
                        StockTransfer::STATUS_IN_TRANSIT => 'warning',
                        StockTransfer::STATUS_CANCELLED => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('creator.name')->label('Created By'),
                Tables\Columns\TextColumn::make('receiver.name')->label('Received By')->placeholder('—'),
            ])
            ->actions([
                Tables\Actions\Action::make('dispatch')
                    ->label('Dispatch')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->visible(static function (StockTransfer $record): bool {
                        $user = auth()->user();

                        return $record->status === StockTransfer::STATUS_DRAFT
                            && $user instanceof User
                            && app(AccessServiceContract::class)->can($user, 'warehouse.transfers.post', $record->from_branch_id);
                    })
                    ->action(static function (StockTransfer $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        app(StockTransferServiceContract::class)->dispatch($record, $user);
                        Notification::make()->title("Transfer {$record->transfer_no} dispatched")->success()->send();
                    }),
                Tables\Actions\Action::make('receive')
                    ->label('Receive')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(static function (StockTransfer $record): bool {
                        $user = auth()->user();

                        return $record->status === StockTransfer::STATUS_IN_TRANSIT
                            && $user instanceof User
                            && app(AccessServiceContract::class)->can($user, 'warehouse.transfers.post', $record->to_branch_id);
                    })
                    ->action(static function (StockTransfer $record): void {
                        $user = auth()->user();
                        if (! $user instanceof User) {
                            return;
                        }

                        app(StockTransferServiceContract::class)->receive($record, $user);
                        Notification::make()->title("Transfer {$record->transfer_no} received")->success()->send();
                    }),
                Tables\Actions\EditAction::make()
                    ->visible(static fn (StockTransfer $record): bool => $record->status === StockTransfer::STATUS_DRAFT),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockTransfers::route('/'),
            'create' => Pages\CreateStockTransfer::route('/create'),
            'edit' => Pages\EditStockTransfer::route('/{record}/edit'),
        ];
    }
}
