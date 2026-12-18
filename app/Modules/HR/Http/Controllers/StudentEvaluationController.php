<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Models\FacultyEvaluation;
use App\Modules\HR\Services\FacultyEvaluationService;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class StudentEvaluationController
{
    private const STUDENT_SESSION = 'faculty_evaluation.student_id';

    public function __construct(private FacultyEvaluationService $evaluations) {}

    public function login(Request $request): View|RedirectResponse
    {
        return $this->student($request)
            ? redirect()->route('student-evaluation.index')
            : view('hr::evaluation.login');
    }

    public function signIn(Request $request): RedirectResponse
    {
        $data = $request->validate(['student_no' => ['required', 'string', 'max:20']]);
        $student = Student::query()->active()->where('student_no', $data['student_no'])->first();

        if (! $student) {
            throw ValidationException::withMessages(['student_no' => 'Enter an active PWC student number.']);
        }

        $request->session()->regenerate(destroy: true);
        $request->session()->put(self::STUDENT_SESSION, $student->getKey());

        return redirect()->route('student-evaluation.index');
    }

    public function index(Request $request): View|RedirectResponse
    {
        $student = $this->student($request);
        if (! $student) {
            return redirect()->route('student-evaluation.login');
        }

        $evaluations = $this->evaluations->availableTo($student)
            ->with(['instructor', 'subject', 'section', 'term'])
            ->withExists(['responses as submitted' => fn ($query) => $query->where('student_id', $student->getKey())])
            ->orderBy('closes_on')->orderBy('id')->get();

        return view('hr::evaluation.index', ['evaluations' => $evaluations, 'fromPortal' => $this->portalStudent() !== null]);
    }

    public function show(Request $request, FacultyEvaluation $evaluation): View|RedirectResponse
    {
        $student = $this->student($request);
        if (! $student) {
            return redirect()->route('student-evaluation.login');
        }

        abort_unless($this->evaluations->availableTo($student)->whereKey($evaluation->getKey())->exists(), 404);

        if ($evaluation->responses()->where('student_id', $student->getKey())->exists()) {
            return redirect()->route('student-evaluation.index')->with('status', 'You already submitted this evaluation.');
        }

        $evaluation->load(['instructor', 'subject', 'section', 'term']);

        return view('hr::evaluation.form', ['evaluation' => $evaluation, 'questionnaire' => $evaluation->questionnaire()]);
    }

    public function submit(Request $request, FacultyEvaluation $evaluation): RedirectResponse
    {
        $student = $this->student($request);
        if (! $student) {
            return redirect()->route('student-evaluation.login');
        }

        $saved = $this->evaluations->submit($student, $evaluation, $request->only('answers'));

        return redirect()->route('student-evaluation.index')->with('status',
            $saved ? 'Your evaluation was submitted.' : 'You already submitted this evaluation.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(self::STUDENT_SESSION);
        $request->session()->regenerate(destroy: true);

        return redirect()->route('student-evaluation.login');
    }

    /** The student of this evaluation sign-in, else the student signed in on the Student Portal (Faculty Evaluation). */
    private function student(Request $request): ?Student
    {
        $id = $request->session()->get(self::STUDENT_SESSION);

        return ($id ? Student::query()->active()->find($id) : null) ?? $this->portalStudent();
    }

    private function portalStudent(): ?Student
    {
        $student = Auth::guard('student')->user();

        return $student instanceof Student && $student->status === StudentStatus::Active && ! $student->portal_requires_setup ? $student : null;
    }
}
