<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Modules\Warehouse\Filament\Resources\CountSessionResource\Pages;
use App\Modules\Warehouse\Models\CountLine;
use App\Modules\Warehouse\Models\CountSession;
use App\Modules\Warehouse\Models\Zone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class CountSessionResource extends Resource
{
    protected static ?string $model = CountSession::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Stock Counts';

    protected static ?int $navigationSort = 30;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Count Session')->schema([
                Forms\Components\Select::make('type')
                    ->options([
                        CountSession::TYPE_CYCLE => 'Cycle Count',
                        CountSession::TYPE_SURPRISE => 'Surprise Count',
                        CountSession::TYPE_MONTHLY_FULL => 'Monthly Full Count',
                        CountSession::TYPE_SPOT => 'Daily Spot Count',
                        CountSession::TYPE_WEEKLY_SECTION => 'Weekly Section Count',
                    ])
                    ->default(CountSession::TYPE_CYCLE)
                    ->required(),
                Forms\Components\DatePicker::make('planned_date')
                    ->default(now('Africa/Addis_Ababa')->toDateString())
                    ->required(),
                Forms\Components\Select::make('zone_id')
                    ->label('Zone (optional)')
                    ->options(static fn (): array => Zone::query()->pluck('name', 'id')->all())
                    ->searchable(),
                Forms\Components\Select::make('witness_user_id')
                    ->label('Witness (Finance or Quality — required for Monthly Full)')
                    ->options(static fn (): array => DB::table('users')->pluck('name', 'id')->all())
                    ->searchable(),
                Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Session Header')->schema([
                Infolists\Components\TextEntry::make('count_no')->label('Count No'),
                Infolists\Components\TextEntry::make('type')->badge(),
                Infolists\Components\TextEntry::make('planned_date')->date('Y-m-d'),
                Infolists\Components\TextEntry::make('status')->badge(),
                Infolists\Components\TextEntry::make('zone.name')->label('Zone')->placeholder('All Zones'),
                Infolists\Components\TextEntry::make('witness.name')->label('Witness')->placeholder('—'),
            ])->columns(3),
            Infolists\Components\Section::make('Count Lines')->schema([
                Infolists\Components\RepeatableEntry::make('lines')
                    ->schema([
                        Infolists\Components\TextEntry::make('product_id')
                            ->label('SKU')
                            ->formatStateUsing(static fn (int $state): string => (string) (DB::table('products')->where('id', $state)->value('code') ?? "SKU #{$state}")),
                        Infolists\Components\TextEntry::make('location.code')->label('Location')->placeholder('—'),
                        Infolists\Components\TextEntry::make('count1_cases')->label('Count 1 Cases')->placeholder('Pending'),
                        Infolists\Components\TextEntry::make('count1_loose')->label('Count 1 Loose')->placeholder('—'),
                        Infolists\Components\TextEntry::make('system_units')
                            ->label('System Units')
                            ->visible(static fn (CountLine $record): bool => ! in_array($record->session->status, [CountSession::STATUS_PLANNED, CountSession::STATUS_COUNTING], true)),
                        Infolists\Components\TextEntry::make('variance_units')
                            ->label('Variance Units')
                            ->visible(static fn (CountLine $record): bool => ! in_array($record->session->status, [CountSession::STATUS_PLANNED, CountSession::STATUS_COUNTING], true)),
                        Infolists\Components\TextEntry::make('reason_code')->label('Reason')->placeholder('—'),
                    ])
                    ->columns(4),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('count_no')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('type')->badge(),
                Tables\Columns\TextColumn::make('planned_date')->date('Y-m-d')->sortable(),
                Tables\Columns\TextColumn::make('zone.name')->label('Zone')->placeholder('All'),
                Tables\Columns\TextColumn::make('witness.name')->label('Witness')->placeholder('—'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(static fn (string $state): string => match ($state) {
                        CountSession::STATUS_PLANNED => 'gray',
                        CountSession::STATUS_COUNTING => 'warning',
                        CountSession::STATUS_SYSTEM_ENTERED => 'info',
                        CountSession::STATUS_REVIEWING => 'primary',
                        CountSession::STATUS_CLOSED => 'success',
                        default => 'gray',
                    }),
            ])
            ->defaultSort('id', 'desc')
            ->actions([
                Tables\Actions\ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCountSessions::route('/'),
            'create' => Pages\CreateCountSession::route('/create'),
            'view' => Pages\ViewCountSession::route('/{record}'),
        ];
    }
}
