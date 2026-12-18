<?php

namespace App\Filament\Auth;

use App\Models\User;
use App\Modules\Students\Http\Controllers\ParentPortalController;
use App\Modules\Students\Http\Controllers\StudentPortalController;
use App\Modules\Students\Services\ParentPortalAccounts;
use App\Modules\Students\Services\StudentPortalAccounts;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * The one sign-in page (user request 2026-12-18): staff, faculty, students and parents all sign in here with their
 * username and password. A staff account opens Administration, or the Faculty Portal for faculty with no other role
 * or page; otherwise the student, then the parent, account of that username is tried (the Student / Parent Portal
 * sign-in, with its first-time setup). The old Student/Parent and Faculty sign-in pages forward here. Administration
 * (web guard) and the Faculty portal (faculty guard) share a sign-in: someone already signed in on one of them, whose
 * account may also use this one, is signed in here without the form (user request 2026-12-11).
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

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        try {
            $response = parent::authenticate();
        } catch (ValidationException $staffFailure) {
            // Not a staff account: a student or parent account of that username.
            $portalUrl = $this->signInStudentOrParent() ?? throw $staffFailure;
            $this->redirect($portalUrl);

            return null;
        }

        $user = Filament::auth()->user();
        if ($response !== null && $this->isAdminPanel() && $user instanceof User && self::opensFacultyPortal($user)) {
            session()->forget('url.intended');
            $this->redirect(Filament::getPanel('faculty')->getUrl());

            return null;
        }

        return $response;
    }

    /**
     * Sign-ins per minute from one IP address. Students, parents and staff share this page (often one school network
     * address), so more than Filament's 5.
     */
    private const SIGN_INS_PER_MINUTE_PER_IP = 20;

    protected function rateLimit($maxAttempts, $decaySeconds = 60, $method = null, $component = null)
    {
        $method ??= 'authenticate';

        return parent::rateLimit($method === 'authenticate' ? max($maxAttempts, self::SIGN_INS_PER_MINUTE_PER_IP) : $maxAttempts,
            $decaySeconds, $method, $component);
    }

    /** Faculty with no role but teacher (and employee) and no page given directly land on the Faculty Portal. */
    public static function opensFacultyPortal(User $user): bool
    {
        return $user->canAccessFacultyPortal() && $user->getRoleNames()->diff(['teacher', 'employee'])->isEmpty()
            && ! $user->permissions()->exists();
    }

    private function isAdminPanel(): bool
    {
        return Filament::getCurrentOrDefaultPanel()?->getId() === 'admin';
    }

    /**
     * The student, else the parent, account of the username: signed in as on the Student / Parent Portal sign-in
     * (first-time setup included). Returns where to go, null when there is no such account; its own message
     * (wrong password, ask for a temporary password ...) is shown when there is.
     */
    private function signInStudentOrParent(): ?string
    {
        $username = trim((string) ($this->data['username'] ?? ''));
        if (! $this->isAdminPanel() || $username === '') {
            return null;
        }
        // Both when a student and a parent have the same username: the one the password is for.
        $controllers = array_keys(array_filter([
            StudentPortalController::class => app(StudentPortalAccounts::class)->findForLogin($username) !== null,
            ParentPortalController::class => app(ParentPortalAccounts::class)->findForLogin($username) !== null,
        ]));
        $firstFailure = null;
        foreach ($controllers as $controller) {
            $request = Request::create(url('/'), 'POST', ['username' => $username, 'password' => (string) ($this->data['password'] ?? '')]);
            $request->setLaravelSession(session()->driver());
            try {
                return app()->call([app($controller), 'authenticate'], ['request' => $request])->getTargetUrl();
            } catch (ValidationException $failure) {
                $firstFailure ??= $failure;
            }
        }

        return $firstFailure === null ? null
            : throw ValidationException::withMessages(['data.username' => collect($firstFailure->errors())->flatten()->first()]);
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
        return 'Students, parents, faculty and staff: sign in with your username.';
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
