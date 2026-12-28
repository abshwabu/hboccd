<?php

namespace App\Modules\Core\Filament\Pages\Auth;

use Filament\Forms\Components\Component;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Pages\Auth\EditProfile as BaseEditProfile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class EditProfile extends BaseEditProfile
{
    public static function getLabel(): string
    {
        return 'Profile & Change Password';
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Account Information')
                    ->description('Update your personal details.')
                    ->schema([
                        $this->getNameFormComponent(),
                        TextInput::make('username')
                            ->label('Username')
                            ->disabled()
                            ->dehydrated(false),
                        TextInput::make('phone')
                            ->label('Phone')
                            ->tel()
                            ->maxLength(32),
                        $this->getEmailFormComponent(),
                    ])
                    ->columns(2),
                Section::make('Change Password')
                    ->description('Leave blank to keep your current password. To set a new password, enter your current password first.')
                    ->schema([
                        $this->getCurrentPasswordFormComponent(),
                        $this->getPasswordFormComponent(),
                        $this->getPasswordConfirmationFormComponent(),
                    ]),
            ]);
    }

    protected function getCurrentPasswordFormComponent(): Component
    {
        return TextInput::make('current_password')
            ->label('Current Password')
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->autocomplete('current-password')
            ->required(fn (Get $get): bool => filled($get('password')))
            ->rule('current_password')
            ->dehydrated(false);
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label('New Password')
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->rule(Password::default())
            ->autocomplete('new-password')
            ->dehydrated(fn ($state): bool => filled($state))
            ->dehydrateStateUsing(fn ($state): string => Hash::make($state))
            ->live(debounce: 300)
            ->same('passwordConfirmation')
            ->validationAttribute('new password');
    }

    protected function getPasswordConfirmationFormComponent(): Component
    {
        return TextInput::make('passwordConfirmation')
            ->label('Confirm New Password')
            ->password()
            ->revealable(filament()->arePasswordsRevealable())
            ->required(fn (Get $get): bool => filled($get('password')))
            ->string()
            ->visible(fn (Get $get): bool => filled($get('password')))
            ->dehydrated(false);
    }

    protected function afterSave(): void
    {
        $this->data['current_password'] = null;
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Profile & password updated successfully';
    }
}
