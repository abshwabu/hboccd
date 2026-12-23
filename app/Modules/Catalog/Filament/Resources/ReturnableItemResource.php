<?php

namespace App\Modules\Catalog\Filament\Resources;

use App\Modules\Catalog\Filament\Resources\ReturnableItemResource\Pages;
use App\Modules\Catalog\Models\ReturnableDeposit;
use App\Modules\Catalog\Models\ReturnableItem;
use App\Support\CodeGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ReturnableItemResource extends Resource
{
    protected static ?string $model = ReturnableItem::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-path';

    protected static ?string $navigationGroup = 'Empties';

    protected static ?int $navigationSort = 10;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->required()
                ->maxLength(160)
                ->live(onBlur: true)
                ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                    if (blank($state) || filled($get('code'))) {
                        return;
                    }

                    $set('code', CodeGenerator::fromName($state, 64, 'returnable_items'));
                }),
            Forms\Components\TextInput::make('code')
                ->required()
                ->maxLength(64)
                ->unique(ignoreRecord: true)
                ->helperText('Auto-generated from name. You can still edit it.'),
            Forms\Components\Select::make('type')
                ->required()
                ->options([
                    ReturnableItem::TYPE_BOTTLE => 'Bottle',
                    ReturnableItem::TYPE_CRATE => 'Crate',
                    ReturnableItem::TYPE_PALLET => 'Pallet',
                ]),
            Forms\Components\Repeater::make('deposits')
                ->relationship()
                ->schema([
                    Forms\Components\TextInput::make('deposit_amount')->numeric()->required(),
                    Forms\Components\Select::make('vat_treatment')
                        ->required()
                        ->options([
                            ReturnableDeposit::VAT_NONE => 'None',
                            ReturnableDeposit::VAT_INCLUSIVE => 'Inclusive',
                            ReturnableDeposit::VAT_EXCLUSIVE => 'Exclusive',
                        ])
                        ->default(ReturnableDeposit::VAT_NONE),
                    Forms\Components\DatePicker::make('effective_from')->required(),
                    Forms\Components\DatePicker::make('effective_to')->nullable(),
                ])
                ->columns(4)
                ->defaultItems(0),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('type')->badge(),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReturnableItems::route('/'),
            'create' => Pages\CreateReturnableItem::route('/create'),
            'edit' => Pages\EditReturnableItem::route('/{record}/edit'),
        ];
    }
}
