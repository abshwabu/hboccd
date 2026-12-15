<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Warehouse\Filament\Resources\PickListResource\Pages\ListPickLists;
use App\Modules\Warehouse\Models\PickList;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PickListResource extends Resource
{
    protected static ?string $model = PickList::class;

    protected static ?string $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Pick List Board';

    protected static ?int $navigationSort = 65;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'warehouse.stock.view');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('pick_no')->label('Pick #')->searchable()->sortable(),
                TextColumn::make('source_type')->label('Source')->badge(),
                TextColumn::make('source_id')->label('Source #'),
                TextColumn::make('truck_route_ref')->label('Truck / Route')->searchable()->placeholder('—'),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('picker.name')->label('Picker')->placeholder('—'),
                TextColumn::make('verifier.name')->label('Verifier')->placeholder('—'),
                TextColumn::make('verified_at')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(array_combine(PickList::STATUSES, PickList::STATUSES)),
                SelectFilter::make('source_type')->options(array_combine(PickList::SOURCE_TYPES, PickList::SOURCE_TYPES)),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPickLists::route('/'),
        ];
    }
}
