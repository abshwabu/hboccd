<?php

namespace App\Modules\Warehouse\Filament\Resources;

use App\Modules\Warehouse\Filament\Resources\ZoneResource\Pages;
use App\Modules\Warehouse\Models\Zone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class ZoneResource extends Resource
{
    protected static ?string $model = Zone::class;

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?int $navigationSort = 10;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->required()
                ->maxLength(160)
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                    if (blank($state) || filled($get('code'))) {
                        return;
                    }

                    $base = Str::upper(Str::limit(Str::slug($state, '-'), 34, ''));
                    $code = $base;
                    $suffix = 2;

                    while (Zone::query()->where('code', $code)->exists()) {
                        $code = "{$base}-{$suffix}";
                        $suffix++;
                    }

                    $set('code', $code);
                }),
            Forms\Components\TextInput::make('code')
                ->required()
                ->maxLength(40)
                ->helperText('Auto-generated from zone name. You can still edit it.'),
            Forms\Components\Select::make('type')
                ->options([
                    Zone::TYPE_MAIN => 'Main Store',
                    Zone::TYPE_SUB_MAIN => 'Sub-Main Store',
                    Zone::TYPE_RECEIVING => 'Receiving',
                    Zone::TYPE_LOADING_BAY => 'Loading Bay',
                    Zone::TYPE_QUARANTINE => 'Quarantine',
                    Zone::TYPE_EMPTIES => 'Empties',
                    Zone::TYPE_EXPIRED_HOLD => 'Expired Hold',
                    Zone::TYPE_RETURNS => 'Returns',
                ])
                ->required(),
            Forms\Components\Toggle::make('is_active')
                ->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('type')->badge()->sortable(),
                Tables\Columns\TextColumn::make('locations_count')->counts('locations')->label('Locations'),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options([
                    Zone::TYPE_MAIN => 'Main Store',
                    Zone::TYPE_SUB_MAIN => 'Sub-Main Store',
                    Zone::TYPE_RECEIVING => 'Receiving',
                    Zone::TYPE_LOADING_BAY => 'Loading Bay',
                    Zone::TYPE_QUARANTINE => 'Quarantine',
                    Zone::TYPE_EMPTIES => 'Empties',
                    Zone::TYPE_EXPIRED_HOLD => 'Expired Hold',
                    Zone::TYPE_RETURNS => 'Returns',
                ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListZones::route('/'),
            'create' => Pages\CreateZone::route('/create'),
            'edit' => Pages\EditZone::route('/{record}/edit'),
        ];
    }
}
