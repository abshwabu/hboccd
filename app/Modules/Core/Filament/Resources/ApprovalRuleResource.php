<?php

namespace App\Modules\Core\Filament\Resources;

use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Filament\Resources\ApprovalRuleResource\Pages;
use App\Modules\Core\Models\ApprovalRule;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class ApprovalRuleResource extends Resource
{
    protected static ?string $model = ApprovalRule::class;

    protected static ?string $navigationIcon = 'heroicon-o-check-badge';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 50;

    public static function form(Form $form): Form
    {
        $roleOptions = array_combine(
            RolesAndPermissionsSeeder::ROLES,
            RolesAndPermissionsSeeder::ROLES,
        );

        return $form->schema([
            Forms\Components\TextInput::make('document_type')
                ->required()
                ->maxLength(160)
                ->placeholder('e.g. sales_order, purchase_order, stock_adjustment'),
            Forms\Components\Select::make('branch_id')
                ->relationship('branch', 'name')
                ->nullable()
                ->placeholder('Global (all branches)'),
            Forms\Components\TextInput::make('min_value')
                ->numeric()
                ->required()
                ->default('0.00'),
            Forms\Components\TextInput::make('max_value')
                ->numeric()
                ->nullable(),
            Forms\Components\Select::make('steps')
                ->label('Approval Steps (in order)')
                ->options($roleOptions)
                ->multiple()
                ->required(),
            Forms\Components\Toggle::make('is_active')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('document_type')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('branch.code')->placeholder('Global'),
                Tables\Columns\TextColumn::make('min_value')->label('Min (ETB)'),
                Tables\Columns\TextColumn::make('max_value')->label('Max (ETB)')->placeholder('No limit'),
                Tables\Columns\TextColumn::make('steps')->badge(),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApprovalRules::route('/'),
            'create' => Pages\CreateApprovalRule::route('/create'),
            'edit' => Pages\EditApprovalRule::route('/{record}/edit'),
        ];
    }
}
