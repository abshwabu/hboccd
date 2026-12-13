<?php

namespace App\Modules\Core\Filament\Resources;

use App\Models\User;
use App\Modules\Core\Filament\Resources\UserResource\Pages;
use App\Modules\Core\Services\PasswordPolicy;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 20;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->required()
                ->maxLength(255),
            Forms\Components\TextInput::make('username')
                ->required()
                ->maxLength(64)
                ->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('phone')
                ->required()
                ->maxLength(32)
                ->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('email')
                ->email()
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('password')
                ->password()
                ->revealable()
                ->rule(PasswordPolicy::rule())
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state)),
            Forms\Components\Select::make('branches')
                ->relationship('branches', 'name')
                ->multiple()
                ->preload(),
            Forms\Components\Repeater::make('roleAssignments')
                ->label('Branch Role Assignments')
                ->relationship()
                ->schema([
                    Forms\Components\Select::make('role_id')
                        ->relationship('role', 'name')
                        ->required(),
                    Forms\Components\Select::make('branch_id')
                        ->relationship('branch', 'name')
                        ->nullable()
                        ->placeholder('All Branches'),
                ])
                ->columns(2)
                ->defaultItems(0),
            Forms\Components\TextInput::make('employee_id')
                ->numeric()
                ->nullable(),
            Forms\Components\Toggle::make('is_active')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('username')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('phone')->searchable(),
                Tables\Columns\TextColumn::make('branches.code')->badge(),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
                Tables\Columns\TextColumn::make('last_login_at')->dateTime()->sortable(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\Action::make('unlock')
                    ->label('Unlock')
                    ->icon('heroicon-o-lock-open')
                    ->visible(fn (User $record): bool => $record->isLocked())
                    ->action(function (User $record): void {
                        $record->forceFill([
                            'failed_login_attempts' => 0,
                            'locked_until' => null,
                        ])->save();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
