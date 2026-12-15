<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Warehouse\Filament\Resources\DispatchSheetResource\Pages\ListDispatchSheets;
use App\Modules\Warehouse\Filament\Resources\DispatchSheetResource\Pages\ViewDispatchSheet;
use App\Modules\Warehouse\Models\DispatchSheet;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DispatchSheetResource extends Resource
{
    protected static ?string $model = DispatchSheet::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-check';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Dispatch Sheets';

    protected static ?int $navigationSort = 66;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (app(AccessServiceContract::class)->can($user, 'warehouse.stock.view')
                || app(AccessServiceContract::class)->can($user, 'van.loads.view'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sheet_no')->label('Sheet #')->searchable()->sortable(),
                TextColumn::make('dispatch_type')->label('Type')->badge(),
                TextColumn::make('vehicle_id')->label('Vehicle')->searchable(),
                TextColumn::make('driver_or_salesman')->label('Driver / Salesman')->searchable(),
                TextColumn::make('route')->placeholder('—'),
                TextColumn::make('seal_no')->label('Seal #')->placeholder('—'),
                IconColumn::make('space_kept_for_returns')->label('Return Space')->boolean(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('dispatched_at')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(array_combine(DispatchSheet::STATUSES, DispatchSheet::STATUSES)),
                SelectFilter::make('dispatch_type')->options(array_combine(DispatchSheet::TYPES, DispatchSheet::TYPES)),
            ])
            ->actions([
                ViewAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Section::make('Dispatch Sheet Summary')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('sheet_no')->label('Sheet #'),
                        TextEntry::make('dispatch_type')->badge(),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('vehicle_id')->label('Vehicle Plate'),
                        TextEntry::make('driver_or_salesman')->label('Driver / Salesman'),
                        TextEntry::make('route')->placeholder('—'),
                        TextEntry::make('seal_no')->label('Seal #')->placeholder('—'),
                        IconEntry::make('space_kept_for_returns')->label('Space Kept for Returns')->boolean(),
                        TextEntry::make('dispatched_at')->dateTime()->placeholder('Not yet dispatched'),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDispatchSheets::route('/'),
            'view' => ViewDispatchSheet::route('/{record}'),
        ];
    }
}
