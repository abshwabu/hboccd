<?php

namespace App\Modules\Parties\Filament\Resources;

use App\Modules\Parties\Filament\Resources\ReasonCodeResource\Pages;
use App\Modules\Parties\Models\ReasonCode;
use App\Support\CodeGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ReasonCodeResource extends Resource
{
    protected static ?string $model = ReasonCode::class;

    protected static ?string $navigationGroup = 'Administration';

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?int $navigationSort = 60;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('type')
                ->options([
                    ReasonCode::TYPE_STOCK_COUNT => 'Stock Count',
                    ReasonCode::TYPE_SHORT_PICK => 'Short Pick',
                    ReasonCode::TYPE_ADJUSTMENT => 'Adjustment',
                    ReasonCode::TYPE_LOSS => 'Loss',
                ])
                ->required(),
            Forms\Components\TextInput::make('label')
                ->required()
                ->maxLength(200)
                ->live(onBlur: true)
                ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                    if (blank($state) || filled($get('code'))) {
                        return;
                    }

                    $set('code', CodeGenerator::fromName($state, 30, 'reason_codes'));
                }),
            Forms\Components\TextInput::make('code')
                ->required()
                ->maxLength(30)
                ->helperText('Auto-generated from label. You can still edit it.'),
            Forms\Components\Toggle::make('is_active')
                ->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('type')->badge()->sortable(),
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('label')->searchable(),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')->options([
                    ReasonCode::TYPE_STOCK_COUNT => 'Stock Count',
                    ReasonCode::TYPE_SHORT_PICK => 'Short Pick',
                    ReasonCode::TYPE_ADJUSTMENT => 'Adjustment',
                    ReasonCode::TYPE_LOSS => 'Loss',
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
            'index' => Pages\ListReasonCodes::route('/'),
            'create' => Pages\CreateReasonCode::route('/create'),
            'edit' => Pages\EditReasonCode::route('/{record}/edit'),
        ];
    }
}
