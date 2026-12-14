<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Enums\StudentPortalPage;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Services\ParentPortalAccounts;
use App\Modules\Students\Services\StudentPortalService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ParentPortalController
{
    private const SETUP_SESSION = 'parent_portal_setup';

    public function __construct(private ParentPortalAccounts $accounts) {}

    public function login(): View|RedirectResponse
    {
        $guardian = Auth::guard('parent')->user();

        return $guardian instanceof Guardian && $guardian->portal_enabled && $guardian->portalStudents()->exists()
            ? redirect()->route('parent-portal.home')
            : view('students::portal.login', ['isParentPortal' => true]);
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:72'],
        ]);
        $guard = Auth::guard('parent');
        if (! $guard->attempt([
            'portal_username' => Str::lower(trim($data['username'])),
            'portal_enabled' => true,
            'password' => $data['password'],
            fn (Builder $query): Builder => $query->whereHas('portalStudents'),
        ])) {
            throw ValidationException::withMessages(['username' => 'The username or password is incorrect.']);
        }

        return $this->startSession($request, $guard->user());
    }

    public function verifySetupLink(Request $request, Guardian $guardian, string $token): RedirectResponse
    {
        $proof = hash('sha256', $token);
        abort_unless($this->accounts->canCompleteSetup($guardian, $proof), 404);

        $request->session()->regenerate(destroy: true);
        $request->session()->put(self::SETUP_SESSION, ['guardian' => $guardian->id, 'proof' => $proof]);

        return redirect()->route('parent-portal.setup')->header('Referrer-Policy', 'no-referrer');
    }

    public function setup(Request $request): View|RedirectResponse
    {
        $pending = $request->session()->get(self::SETUP_SESSION, []);
        $guardian = isset($pending['guardian'], $pending['proof']) ? Guardian::query()->find($pending['guardian']) : null;
        if ($guardian === null || ! $this->accounts->canCompleteSetup($guardian, $pending['proof'])) {
            return redirect()->route('parent-portal.login');
        }

        return view('students::portal.parent-setup', ['guardian' => $guardian]);
    }

    public function completeSetup(Request $request): RedirectResponse
    {
        $pending = $request->session()->get(self::SETUP_SESSION, []);
        if (! isset($pending['guardian'], $pending['proof'])) {
            return redirect()->route('parent-portal.login');
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'min:10', 'confirmed', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('Choose a shorter password (72 bytes maximum).');
                }
                if (is_string($value) && str_contains($value, "\0")) {
                    $fail('The password contains an invalid character.');
                }
            }],
        ]);
        $guardian = $this->accounts->completeSetup($pending['guardian'], $pending['proof'], $data['password']);
        if ($guardian === null) {
            $request->session()->forget(self::SETUP_SESSION);

            return redirect()->route('parent-portal.login');
        }

        Auth::guard('parent')->login($guardian);

        return $this->startSession($request, $guardian);
    }

    public function show(Request $request, StudentPortalService $portal, StudentPortalPage $screen = StudentPortalPage::Enrollment): View|RedirectResponse
    {
        $guardian = $request->user('parent');
        if (! $guardian instanceof Guardian || ! $guardian->portal_enabled) {
            return $this->logout($request);
        }

        $students = $guardian->portalStudents()->orderBy('students.last_name')->orderBy('students.first_name')->orderBy('students.id')->get();
        if ($students->isEmpty()) {
            return $this->logout($request);
        }

        $studentId = $request->query('student');
        $student = $studentId === null ? $students->first() : $students->find(filter_var($studentId, FILTER_VALIDATE_INT) ?: 0);
        abort_if($student === null, 404);

        return view('students::portal.index', [
            'portalRoute' => 'parent-portal',
            'linkedStudents' => $students,
            ...$portal->viewData($screen, $student, $request->query()),
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('parent')->logout();
        $request->session()->forget(['password_hash_parent', self::SETUP_SESSION]);
        $request->session()->regenerate(destroy: true);

        return redirect()->route('parent-portal.login');
    }

    private function startSession(Request $request, Guardian $guardian): RedirectResponse
    {
        $request->session()->forget(self::SETUP_SESSION);
        $request->session()->regenerate(destroy: true);
        $request->session()->put('password_hash_parent', Auth::guard('parent')->hashPasswordForCookie($guardian->getAuthPassword()));

        return redirect()->route('parent-portal.home');
    }
}
