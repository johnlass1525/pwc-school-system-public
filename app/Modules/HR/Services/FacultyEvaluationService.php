<?php

namespace App\Modules\HR\Services;

use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\FacultyEvaluation;
use App\Modules\HR\Models\FacultyQuestionnaire;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FacultyEvaluationService
{
    /** @param array{class_schedule_id: int|string, term_id: int|string, instructor_id?: int|string, faculty_questionnaire_id?: int|string, title: string, opens_on: string, closes_on: string, is_published: bool} $data */
    public function create(array $data): FacultyEvaluation
    {
        $schedule = $this->classes()
            ->with('instructor')
            ->where('term_id', $data['term_id'])
            ->find($data['class_schedule_id']);

        if (! $schedule) {
            throw ValidationException::withMessages(['class_schedule_id' => 'Select a class in this school term.']);
        }

        $instructor = $this->scheduledInstructor($schedule)
            ?? Employee::query()->active()->find($data['instructor_id'] ?? null);

        if (! $instructor) {
            throw ValidationException::withMessages(['instructor_id' => 'Select an active instructor for this class.']);
        }

        $questionnaire = FacultyQuestionnaire::query()->locked()
            ->when(isset($data['faculty_questionnaire_id']), fn (Builder $query) => $query->whereKey($data['faculty_questionnaire_id']))
            ->oldest('id')->first();

        if (! $questionnaire) {
            throw ValidationException::withMessages(['faculty_questionnaire_id' => 'Select a locked questionnaire.']);
        }

        return FacultyEvaluation::query()->create([
            ...Arr::only($data, ['title', 'opens_on', 'closes_on', 'is_published']),
            ...$schedule->only(['term_id', 'section_id', 'subject_id', 'subject_term']),
            'instructor_id' => $instructor->getKey(),
            'faculty_questionnaire_id' => $questionnaire->getKey(),
            'questionnaire_version' => FacultyEvaluation::QUESTIONNAIRE_VERSION,
        ]);
    }

    public function classes(): Builder
    {
        return ClassSchedule::query()
            ->whereHas('section', fn (Builder $query) => $query->whereNull('sections.deleted_at'))
            ->whereHas('subject', fn (Builder $query) => $query->whereNull('subjects.deleted_at'));
    }

    public function scheduledInstructor(ClassSchedule $schedule): ?Employee
    {
        return $schedule->instructor?->trashed() ? null : $schedule->instructor;
    }

    public function availableTo(Student $student): Builder
    {
        $subjects = EnrollmentSubject::query()
            ->selectRaw('1')
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_subjects.enrollment_id')
            ->where('enrollments.student_id', $student->getKey())
            ->whereNull('enrollments.deleted_at')
            ->whereIn('enrollments.status', [EnrollmentStatus::Enrolled, EnrollmentStatus::Completed])
            ->whereNull('enrollment_subjects.dropped_on')
            ->where(fn (Builder $query) => $query->whereNull('enrollment_subjects.remark')
                ->orWhereNotIn('enrollment_subjects.remark', SubjectRemark::dropped()))
            ->whereColumn('enrollments.term_id', 'faculty_evaluations.term_id')
            ->whereColumn('enrollment_subjects.subject_id', 'faculty_evaluations.subject_id')
            ->whereRaw('COALESCE(enrollment_subjects.section_id, enrollments.section_id) = faculty_evaluations.section_id');

        return FacultyEvaluation::query()->open()->whereExists($subjects);
    }

    /** Return false if the student has already submitted this evaluation. */
    public function submit(Student $student, FacultyEvaluation $evaluation, array $input): bool
    {
        return DB::transaction(function () use ($student, $evaluation, $input): bool {
            $evaluation = FacultyEvaluation::query()->lockForUpdate()->findOrFail($evaluation->getKey());
            abort_unless($this->availableTo($student)->whereKey($evaluation->getKey())->exists(), 404);

            if ($evaluation->responses()->where('student_id', $student->getKey())->exists()) {
                return false;
            }

            $questionnaire = $evaluation->questionnaire();
            $questions = $this->questions($questionnaire);
            $rules = ['answers' => ['sometimes', 'array:'.implode(',', array_keys($questions))]];
            $attributes = [];

            foreach ($questions as $id => $question) {
                $field = "answers.{$id}";
                $rules[$field] = [
                    $question['required'] ? 'required' : 'nullable',
                    ...($question['type'] === 'rating'
                        ? ['integer', Rule::in(array_keys($questionnaire['ratings']))]
                        : ['string', 'max:2000']),
                ];
                $attributes[$field] = $question['text'];
            }

            $answers = Validator::make($input, $rules, attributes: $attributes)->validate()['answers'] ?? [];

            foreach ($answers as $id => $answer) {
                if ($answer !== null && $questions[$id]['type'] === 'rating') {
                    $answers[$id] = (int) $answer;
                }
            }

            $evaluation->responses()->create(['student_id' => $student->getKey(), 'answers' => $answers]);

            return true;
        });
    }

    /** @return array{responseCount: int, average: ?float, scores: array<int, float>, comments: array<int, list<string>>} */
    public function results(FacultyEvaluation $evaluation): array
    {
        $questions = $this->questions($evaluation->questionnaire());
        $responseCount = 0;
        $counts = $totals = $scores = $comments = [];

        foreach ($evaluation->responses()->select(['id', 'answers'])->lazyById() as $response) {
            $responseCount++;
            foreach ($response->answers as $id => $answer) {
                if ($answer === null || ! isset($questions[$id])) {
                    continue;
                }

                if ($questions[$id]['type'] === 'rating') {
                    $totals[$id] = ($totals[$id] ?? 0) + $answer;
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                } else {
                    $comments[$id][] = $answer;
                }
            }
        }

        foreach ($totals as $id => $total) {
            $scores[$id] = $total / $counts[$id];
        }

        return [
            'responseCount' => $responseCount,
            'average' => $counts ? array_sum($totals) / array_sum($counts) : null,
            'scores' => $scores,
            'comments' => $comments,
        ];
    }

    /** @return array<int, array{text: string, type: string, required: bool}> */
    private function questions(array $questionnaire): array
    {
        return array_replace(...array_column($questionnaire['groups'], 'questions'));
    }
}
