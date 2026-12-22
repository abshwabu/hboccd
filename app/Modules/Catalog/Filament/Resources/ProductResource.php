<?php

namespace App\Modules\Catalog\Filament\Resources;

use App\Modules\Catalog\Filament\Resources\ProductResource\Pages;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCategory;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?int $navigationSort = 15;

    public static function form(Form $form): Form
    {
        $isFullGoods = static function (Get $get): bool {
            $categoryId = $get('category_id');
            if (! is_numeric($categoryId)) {
                return false;
            }

            return ProductCategory::query()->whereKey((int) $categoryId)->value('type') === ProductCategory::TYPE_FULL_GOODS;
        };

        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->required()
                ->maxLength(160)
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, string $operation, Set $set): void {
                    if ($operation !== 'create' || blank($state)) {
                        return;
                    }

                    $base = Str::upper(Str::limit(Str::slug($state, '-'), 58, ''));
                    $code = $base;
                    $suffix = 2;

                    while (Product::query()->where('code', $code)->exists()) {
                        $code = "{$base}-{$suffix}";
                        $suffix++;
                    }

                    $set('code', $code);
                }),
            Forms\Components\TextInput::make('code')
                ->required()
                ->maxLength(64)
                ->unique(ignoreRecord: true)
                ->helperText('Auto-generated from product name when creating. You can still edit it.'),
            Forms\Components\TextInput::make('brand')->required()->maxLength(80),
            Forms\Components\Select::make('category_id')
                ->relationship('category', 'name')
                ->required()
                ->live(),
            Forms\Components\TextInput::make('pack_size')->required()->maxLength(64),
            Forms\Components\TextInput::make('units_per_case')->numeric()->required()->minValue(1),
            Forms\Components\Select::make('uom')
                ->required()
                ->options(['case' => 'Case', 'pack' => 'Pack'])
                ->default('case'),
            Forms\Components\TextInput::make('weight_kg')->numeric()->nullable(),
            Forms\Components\Toggle::make('is_returnable')->default(false),
            Forms\Components\Select::make('excise_class_id')
                ->relationship('exciseClass', 'name')
                ->required($isFullGoods),
            Forms\Components\TextInput::make('shelf_life_days')->numeric()->required()->minValue(1),
            Forms\Components\TextInput::make('min_remaining_shelf_life_days')->numeric()->default(0)->minValue(0),
            Forms\Components\Select::make('status')
                ->required()
                ->options(['active' => 'Active', 'inactive' => 'Inactive'])
                ->default('active'),
            Forms\Components\TextInput::make('barcode')->maxLength(64)->unique(ignoreRecord: true)->nullable(),
            Forms\Components\Section::make('Initial Price Component (Required for Full Goods)')
                ->visible(fn (string $operation, Get $get): bool => $operation === 'create' && $isFullGoods($get))
                ->schema([
                    Forms\Components\TextInput::make('initial_bottler_unit_price')
                        ->label('Bottler Unit Price (ETB, 4 decimals)')
                        ->numeric()
                        ->required($isFullGoods)
                        ->dehydrated(false),
                    Forms\Components\TextInput::make('initial_service_charge_per_case')
                        ->label('Fixed Service Charge per Case (ETB)')
                        ->numeric()
                        ->required($isFullGoods)
                        ->dehydrated(false),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('brand')->sortable(),
                Tables\Columns\TextColumn::make('category.name')->label('Category'),
                Tables\Columns\TextColumn::make('exciseClass.code')->label('Excise')->badge(),
                Tables\Columns\IconColumn::make('is_returnable')->boolean()->label('Returnable'),
                Tables\Columns\TextColumn::make('status')->badge(),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
