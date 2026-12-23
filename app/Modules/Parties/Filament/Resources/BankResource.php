<?php

namespace App\Modules\Parties\Filament\Resources;

use App\Modules\Parties\Filament\Resources\BankResource\Pages;
use App\Modules\Parties\Models\Bank;
use App\Modules\Parties\Models\BankAccount;
use App\Support\CodeGenerator;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class BankResource extends Resource
{
    protected static ?string $model = Bank::class;

    protected static ?string $navigationGroup = 'Finance';

    protected static ?string $navigationIcon = 'heroicon-o-building-library';

    protected static ?int $navigationSort = 10;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Bank Details')
                ->schema([
                    Forms\Components\TextInput::make('name')
                        ->required()
                        ->maxLength(160)
                        ->unique(ignoreRecord: true)
                        ->live(onBlur: true)
                        ->afterStateUpdated(static function (?string $state, Get $get, Set $set): void {
                            if (blank($state) || filled($get('code'))) {
                                return;
                            }

                            $set('code', CodeGenerator::fromName($state, 40, 'banks'));
                        }),
                    Forms\Components\TextInput::make('code')
                        ->required()
                        ->maxLength(40)
                        ->unique(ignoreRecord: true)
                        ->helperText('Auto-generated from bank name. You can still edit it.'),
                    Forms\Components\Toggle::make('is_active')
                        ->default(true),
                ])
                ->columns(2),
            Forms\Components\Section::make('Branch Bank Accounts')
                ->schema([
                    Forms\Components\Repeater::make('accounts')
                        ->relationship('accounts')
                        ->schema([
                            Forms\Components\TextInput::make('account_name')
                                ->required()
                                ->maxLength(200),
                            Forms\Components\TextInput::make('account_no')
                                ->required()
                                ->maxLength(80),
                            Forms\Components\Select::make('type')
                                ->options([
                                    BankAccount::TYPE_COMPANY => 'Company',
                                    BankAccount::TYPE_COLLECTION => 'Collection',
                                ])
                                ->default(BankAccount::TYPE_COLLECTION)
                                ->required(),
                            Forms\Components\Toggle::make('is_active')
                                ->default(true),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->addActionLabel('Add Bank Account'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('accounts_count')->counts('accounts')->label('Branch Accounts'),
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
            'index' => Pages\ListBanks::route('/'),
            'create' => Pages\CreateBank::route('/create'),
            'edit' => Pages\EditBank::route('/{record}/edit'),
        ];
    }
}
