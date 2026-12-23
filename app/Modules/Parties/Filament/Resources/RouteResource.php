<?php

namespace App\Modules\Parties\Filament\Resources;

use App\Modules\Parties\Filament\Resources\RouteResource\Pages;
use App\Modules\Parties\Models\Route;
use App\Support\CodeGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class RouteResource extends Resource
{
    protected static ?string $model = Route::class;

    protected static ?string $navigationGroup = 'Sales';

    protected static ?string $navigationIcon = 'heroicon-o-map';

    protected static ?int $navigationSort = 20;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Route Details')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->required()
                        ->maxLength(160)
                        ->live(onBlur: true)
                        ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                            if (blank($state) || filled($get('code'))) {
                                return;
                            }

                            $set('code', CodeGenerator::fromName($state, 60, 'routes'));
                        }),
                    Forms\Components\TextInput::make('code')
                        ->required()
                        ->maxLength(60)
                        ->helperText('Auto-generated from route name. You can still edit it.'),
                    Forms\Components\Toggle::make('is_active')
                        ->default(true),
                ])
                ->columns(2),
            Forms\Components\Section::make('Outlets on Route')
                ->schema([
                    Forms\Components\Repeater::make('outlets')
                        ->relationship('outlets')
                        ->schema([
                            Forms\Components\TextInput::make('name')
                                ->required()
                                ->maxLength(200)
                                ->live(onBlur: true)
                                ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                                    if (blank($state) || filled($get('code'))) {
                                        return;
                                    }

                                    $set('code', CodeGenerator::fromName($state, 60, 'outlets'));
                                }),
                            Forms\Components\TextInput::make('code')
                                ->required()
                                ->maxLength(60)
                                ->helperText('Auto-generated from outlet name. You can still edit it.'),
                            Forms\Components\Select::make('customer_id')
                                ->label('Linked Customer')
                                ->relationship('customer', 'name')
                                ->searchable()
                                ->preload()
                                ->nullable(),
                            Forms\Components\TextInput::make('address')->maxLength(255),
                            Forms\Components\Toggle::make('is_active')->default(true),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->addActionLabel('Add Outlet'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('outlets_count')->counts('outlets')->label('Outlets'),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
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
            'index' => Pages\ListRoutes::route('/'),
            'create' => Pages\CreateRoute::route('/create'),
            'edit' => Pages\EditRoute::route('/{record}/edit'),
        ];
    }
}
