<?php

namespace App\Modules\Parties\Filament\Resources;

use App\Modules\Parties\Filament\Resources\SupplierResource\Pages;
use App\Modules\Parties\Models\Supplier;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static ?string $navigationGroup = 'Purchasing';

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?int $navigationSort = 10;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Supplier Details')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->required()
                        ->maxLength(200)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, string $operation, Set $set): void {
                            if ($operation !== 'create' || blank($state)) {
                                return;
                            }

                            $base = Str::upper(Str::limit(Str::slug($state, '-'), 54, ''));
                            $code = $base;
                            $suffix = 2;

                            while (Supplier::query()->where('code', $code)->exists()) {
                                $code = "{$base}-{$suffix}";
                                $suffix++;
                            }

                            $set('code', $code);
                        }),
                    Forms\Components\TextInput::make('code')
                        ->required()
                        ->maxLength(60)
                        ->unique(ignoreRecord: true)
                        ->helperText('Auto-generated from supplier name when creating. You can still edit it.'),
                    Forms\Components\Select::make('type')
                        ->options([
                            Supplier::TYPE_BOTTLER => 'Bottler',
                            Supplier::TYPE_PLANT => 'Plant',
                            Supplier::TYPE_OTHER => 'Other',
                        ])
                        ->default(Supplier::TYPE_OTHER)
                        ->required(),
                    Forms\Components\TextInput::make('contact')
                        ->maxLength(255),
                    Forms\Components\TextInput::make('terms')
                        ->maxLength(120),
                    Forms\Components\Toggle::make('is_active')
                        ->default(true),
                ])
                ->columns(2),
            Forms\Components\Section::make('Bottling / Supply Plants')
                ->schema([
                    Forms\Components\Repeater::make('plants')
                        ->relationship('plants')
                        ->schema([
                            Forms\Components\TextInput::make('name')
                                ->required()
                                ->maxLength(200)
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                    if (blank($state) || filled($get('code'))) {
                                        return;
                                    }

                                    $set('code', Str::upper(Str::limit(Str::slug($state, '-'), 54, '')));
                                }),
                            Forms\Components\TextInput::make('code')
                                ->required()
                                ->maxLength(60)
                                ->helperText('Auto-generated from plant name.'),
                            Forms\Components\TextInput::make('location')->maxLength(200),
                            Forms\Components\Toggle::make('is_active')->default(true),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->addActionLabel('Add Plant'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('type')->badge(),
                Tables\Columns\TextColumn::make('plants_count')->counts('plants')->label('Plants'),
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
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/create'),
            'edit' => Pages\EditSupplier::route('/{record}/edit'),
        ];
    }
}
