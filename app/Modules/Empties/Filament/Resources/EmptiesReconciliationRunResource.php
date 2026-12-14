<?php

namespace App\Modules\Empties\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Empties\Filament\Resources\EmptiesReconciliationRunResource\Pages\ListEmptiesReconciliationRuns;
use App\Modules\Empties\Models\EmptiesReconciliationRun;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EmptiesReconciliationRunResource extends Resource
{
    protected static ?string $model = EmptiesReconciliationRun::class;

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationGroup = 'Empties';

    protected static ?string $navigationLabel = 'Reconciliation Runs';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && app(AccessServiceContract::class)->can($user, 'empties.empties_ledger.view');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('run_no')->label('Run #')->searchable()->sortable(),
                TextColumn::make('period_start')->label('From')->date()->sortable(),
                TextColumn::make('period_end')->label('To')->date()->sortable(),
                TextColumn::make('opening_balance')->label('Opening')->numeric(),
                TextColumn::make('bought_qty')->label('Bought')->numeric(),
                TextColumn::make('delivered_to_customers_qty')->label('Delivered')->numeric(),
                TextColumn::make('collected_from_customers_and_vans_qty')->label('Collected')->numeric(),
                TextColumn::make('returned_to_bottler_qty')->label('To Bottler')->numeric(),
                TextColumn::make('closing_balance')->label('Closing')->numeric(),
                TextColumn::make('variance_pct')->label('Variance %')->suffix('%'),
                IconColumn::make('exceeded_threshold')->label('Alert')->boolean(),
                TextColumn::make('investigation_id')->label('Investigation #')->placeholder('—'),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmptiesReconciliationRuns::route('/'),
        ];
    }
}
