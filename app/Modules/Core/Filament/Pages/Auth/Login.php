<?php

namespace App\Modules\Core\Filament\Pages\Auth;

use App\Modules\Core\Contracts\BranchContextContract;
use App\Modules\Core\Services\AuthService;
use Filament\Facades\Filament;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Http\Responses\Auth\Contracts\LoginResponse;
use Filament\Pages\Auth\Login as BaseLogin;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    public bool $requiresTotp = false;

    /**
     * @return array<int|string, string|Form>
     */
    protected function getForms(): array
    {
        return [
            'form' => $this->form(
                $this->makeForm()
                    ->schema([
                        $this->getIdentifierFormComponent(),
                        $this->getPasswordFormComponent(),
                        $this->getTotpFormComponent(),
                        $this->getRememberFormComponent(),
                    ])
                    ->statePath('data'),
            ),
        ];
    }

    protected function getIdentifierFormComponent(): Component
    {
        return TextInput::make('identifier')
            ->label('Username or Phone')
            ->placeholder('username, +251..., or email')
            ->required()
            ->autocomplete('username')
            ->autofocus()
            ->extraInputAttributes(['tabindex' => 1]);
    }

    protected function getTotpFormComponent(): Component
    {
        return TextInput::make('totp_code')
            ->label('Authenticator Code')
            ->placeholder('6-digit code')
            ->maxLength(6)
            ->visible(fn (): bool => $this->requiresTotp)
            ->required(fn (): bool => $this->requiresTotp)
            ->extraInputAttributes(['inputmode' => 'numeric', 'autocomplete' => 'one-time-code']);
    }

    public function authenticate(): ?LoginResponse
    {
        $data = $this->form->getState();

        $identifier = is_string($data['identifier'] ?? null) ? $data['identifier'] : '';
        $password = is_string($data['password'] ?? null) ? $data['password'] : '';
        $totpCode = is_string($data['totp_code'] ?? null) && $data['totp_code'] !== '' ? $data['totp_code'] : null;
        $remember = (bool) ($data['remember'] ?? false);

        try {
            $user = app(AuthService::class)->attemptLogin(
                identifier: $identifier,
                password: $password,
                totpCode: $totpCode,
                errorField: 'data.identifier',
            );
        } catch (ValidationException $exception) {
            if (array_key_exists('totp_code', $exception->errors())) {
                $this->requiresTotp = true;

                throw ValidationException::withMessages([
                    'data.totp_code' => $exception->errors()['totp_code'],
                ]);
            }

            throw $exception;
        }

        Filament::auth()->login($user, $remember);
        session()->regenerate();
        app(BranchContextContract::class)->resolveForUser($user);

        return app(LoginResponse::class);
    }
}
