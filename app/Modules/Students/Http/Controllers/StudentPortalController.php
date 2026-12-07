<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Students\Enums\StudentPortalPage;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Services\StudentPortalAccounts;
use App\Modules\Students\Services\StudentPortalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudentPortalController
{
    private const SETUP_SESSION = 'student_portal_setup';

    private const VERIFIED_SETUP = 'student_portal_verified_setup';

    private const RESET_SETUP_REFERENCE = 'student_portal_reset_reference';

    public function __construct(private StudentPortalAccounts $accounts) {}

    public function login(): View|RedirectResponse
    {
        $student = Auth::guard('student')->user();

        return $student instanceof Student && $student->status === StudentStatus::Active && ! $student->portal_requires_setup
            ? redirect()->route('student-portal.home')
            : view('students::portal.login');
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:40'],
            'password' => ['required', 'string', 'max:128'],
        ]);

        $request->session()->forget(self::SETUP_SESSION);
        $student = $this->accounts->findForLogin($credentials['username']);
        $guard = Auth::guard('student');
        if ($student && hash_equals($student->student_no, $credentials['password'])
            && ($student->portal_requires_setup || $this->accounts->hasDefaultCredentials($student))) {
            if (! $student->portal_requires_setup) {
                $this->accounts->resetPassword($student);
            }
            $guard->logout();
            $request->session()->forget('password_hash_student');
            $request->session()->regenerate(destroy: true);
            $request->session()->put(self::SETUP_SESSION, $student->id);

            return redirect()->route('student-portal.setup');
        }

        if (! $guard->attempt([
            'id' => $student?->id ?? 0,
            'portal_username' => $student?->portal_username,
            'portal_requires_setup' => false,
            'status' => StudentStatus::Active->value,
            'password' => $credentials['password'],
        ])) {
            $this->accounts->recordFailure($student);
            throw ValidationException::withMessages(['username' => 'The username or password is incorrect.']);
        }

        return $this->startPortalSession($request, $guard->user());
    }

    public function setup(Request $request): View|RedirectResponse
    {
        $student = $this->pendingStudent($request);
        if ($student === null) {
            return redirect()->route('student-portal.login');
        }

        if ($student->portal_setup_requires_approval) {
            $reference = $request->session()->get(self::RESET_SETUP_REFERENCE);
            $approval = $this->accounts->resetSetupApproval($student, $reference);
            if ($approval === null) {
                $reference = $this->accounts->requestResetSetup($student);
                $request->session()->put(self::RESET_SETUP_REFERENCE, $reference);
            }

            return view('students::portal.setup', ['verified' => $approval === true, 'reference' => $reference]);
        }

        return view('students::portal.setup', ['verified' => $this->verifiedSetupHash($request, $student) !== null, 'reference' => null]);
    }

    public function verifySetupLink(Request $request, Student $student, string $token): RedirectResponse
    {
        $hash = hash('sha256', $token);
        abort_unless($student->status === StudentStatus::Active && $student->portal_requires_setup && ! $student->portal_setup_requires_approval
            && $student->portal_setup_code_hash !== null && hash_equals($student->portal_setup_code_hash, $hash), 404);

        $request->session()->regenerate(destroy: true);
        $request->session()->put(self::VERIFIED_SETUP, ['student' => $student->id, 'hash' => $hash]);

        return redirect()->route($this->pendingStudent($request)?->is($student) ? 'student-portal.setup' : 'student-portal.login')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function completeSetup(Request $request): RedirectResponse
    {
        $student = $this->pendingStudent($request);
        if ($student === null) {
            return redirect()->route('student-portal.login');
        }

        $setupHash = $this->verifiedSetupHash($request, $student);
        if ($setupHash === null) {
            return redirect()->route('student-portal.setup');
        }

        $data = $request->validate([
            'username' => ['required', 'string', 'max:40'],
            'password' => ['required', 'string', 'min:6', 'max:64', 'different:username'],
        ]);
        $account = $this->accounts->finishSetup($student, $setupHash, $data['username'], $data['password']);
        if ($account === null) {
            $request->session()->forget(self::VERIFIED_SETUP);

            return redirect()->route('student-portal.setup');
        }

        Auth::guard('student')->login($account);

        return $this->startPortalSession($request, $account);
    }

    private function startPortalSession(Request $request, Student $student): RedirectResponse
    {
        $this->accounts->clearFailures($student);
        $request->session()->forget([self::SETUP_SESSION, self::VERIFIED_SETUP, self::RESET_SETUP_REFERENCE]);
        $request->session()->regenerate(destroy: true);
        $request->session()->put('password_hash_student', Auth::guard('student')->hashPasswordForCookie($student->getAuthPassword()));

        return redirect()->route('student-portal.home');
    }

    private function pendingStudent(Request $request): ?Student
    {
        $id = $request->session()->get(self::SETUP_SESSION);

        return $id ? Student::query()->active()->where('portal_requires_setup', true)->find($id) : null;
    }

    private function verifiedSetupHash(Request $request, Student $student): ?string
    {
        if ($student->portal_setup_requires_approval) {
            $reference = $request->session()->get(self::RESET_SETUP_REFERENCE);

            return $this->accounts->resetSetupApproval($student, $reference) === true ? $student->portal_setup_code_hash : null;
        }

        $verification = $request->session()->get(self::VERIFIED_SETUP, []);

        return ($verification['student'] ?? null) === $student->id && $student->portal_setup_code_hash !== null
            && hash_equals($student->portal_setup_code_hash, $verification['hash']) ? $verification['hash'] : null;
    }

    public function show(Request $request, StudentPortalService $portal, StudentPortalPage $screen = StudentPortalPage::Enrollment): View|RedirectResponse
    {
        $student = $request->user('student');
        if (! $student instanceof Student || $student->status !== StudentStatus::Active || $student->portal_requires_setup) {
            return $this->logout($request);
        }

        $enrollments = $student->enrollments()->with(['term.schoolYear', 'section', 'program', 'gradeLevel'])
            ->get()->sortByDesc(fn (Enrollment $enrollment): array => [$enrollment->term->schoolYear->starts_on->timestamp, $enrollment->term_id])
            ->values();
        $selection = $request->query('enrollment');
        $enrollment = $selection === null ? $enrollments->first() : $enrollments->find(filter_var($selection, FILTER_VALIDATE_INT) ?: 0);
        abort_if($selection !== null && $enrollment === null, 404);

        return view('students::portal.index', [
            'student' => $student,
            'screen' => $screen,
            'enrollments' => $enrollments,
            'enrollment' => $enrollment,
            ...$portal->data($screen, $student, $enrollments, $enrollment),
        ]);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('student')->logout();
        $request->session()->forget(['password_hash_student', self::SETUP_SESSION, self::VERIFIED_SETUP, self::RESET_SETUP_REFERENCE]);
        $request->session()->regenerate(destroy: true);

        return redirect()->route('student-portal.login');
    }
}
