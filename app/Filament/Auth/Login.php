<?php

namespace App\Filament\Auth;

use App\Models\User;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Staff sign in with their username and password. Administration (web guard) and the Faculty portal (faculty guard)
 * share a sign-in: someone already signed in on one of them, whose account may also use this one, is signed in here
 * without the form (user request 2026-12-11).
 */
class Login extends BaseLogin
{
    /** Guards of the staff portals that share a sign-in. */
    private const SHARED_GUARDS = ['web', 'faculty'];

    public function mount(): void
    {
        $this->signInFromOtherPortal();

        parent::mount();
    }

    /** Sign in here with the account already signed in on the other staff portal, when it may use this panel. */
    private function signInFromOtherPortal(): void
    {
        $guard = Filament::auth();
        $panel = Filament::getCurrentPanel();
        if ($guard->check() || $panel === null) {
            return;
        }

        foreach (self::SHARED_GUARDS as $other) {
            if ($other === $panel->getAuthGuard()) {
                continue;
            }
            $user = auth()->guard($other)->user();
            if ($user instanceof User && $user->canAccessPanel($panel)) {
                $guard->login($user);
                session()->regenerate();

                return;
            }
        }
    }

    /** The school seal and name are shown instead (resources/views/filament/auth/login-brand.blade.php). */
    public function hasLogo(): bool
    {
        return false;
    }

    public function getHeading(): string|Htmlable
    {
        return 'Welcome back';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Sign in with your username to continue.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getUsernameFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getRememberFormComponent(),
        ]);
    }

    protected function getUsernameFormComponent(): Component
    {
        return TextInput::make('username')
            ->label('Username')
            ->required()
            ->maxLength(50)
            ->autocomplete('username')
            ->autofocus();
    }

    /** @return array<string, mixed> */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [
            'username' => trim((string) $data['username']),
            'password' => $data['password'],
        ];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.username' => __('filament-panels::auth/pages/login.messages.failed'),
        ]);
    }
}
