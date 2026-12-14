<?php

namespace App\Modules\Sales\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Sales\Filament\Resources\DayClosingResource\Pages\ListDayClosings;
use App\Modules\Sales\Models\DayClosing;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DayClosingResource extends Resource
{
    protected static ?string $model = DayClosing::class;

    protected static ?string $navigationIcon = 'heroicon-o-lock-closed';

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationLabel = 'Supervisor Day Closing';

    protected static ?int $navigationSort = 30;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (app(AccessServiceContract::class)->can($user, 'sales.orders.approve')
                || app(AccessServiceContract::class)->can($user, 'finance.receipts.view'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('business_date')->label('Date')->date()->sortable(),
                TextColumn::make('expected_cash')->label('Expected Cash')->money('ETB'),
                TextColumn::make('counted_cash')->label('Counted Cash')->money('ETB'),
                TextColumn::make('cash_variance')->label('Cash Var')->money('ETB'),
                TextColumn::make('expected_bank')->label('Expected Bank')->money('ETB'),
                TextColumn::make('confirmed_bank')->label('Confirmed Bank')->money('ETB'),
                TextColumn::make('bank_variance')->label('Bank Var')->money('ETB'),
                TextColumn::make('status')->badge(),
                TextColumn::make('closed_at')->dateTime()->placeholder('Open'),
            ])
            ->defaultSort('business_date', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDayClosings::route('/'),
        ];
    }
}
