<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Modules\Warehouse\Filament\Resources\HousekeepingLogResource\Pages;
use App\Modules\Warehouse\Models\HousekeepingLog;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class HousekeepingLogResource extends Resource
{
    protected static ?string $model = HousekeepingLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-sparkles';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Daily Housekeeping';

    protected static ?int $navigationSort = 35;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('log_date')->date('Y-m-d')->sortable(),
                Tables\Columns\TextColumn::make('supervisor.name')->label('Signed By')->placeholder('Unsigned'),
                Tables\Columns\TextColumn::make('signed_at')->dateTime('Y-m-d H:i')->placeholder('—'),
                Tables\Columns\TextColumn::make('notes')->limit(60)->placeholder('—'),
            ])
            ->defaultSort('log_date', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListHousekeepingLogs::route('/'),
        ];
    }
}
