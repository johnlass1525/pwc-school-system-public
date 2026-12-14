<?php

namespace App\Modules\Registrar\Filament\Pages\Concerns;

use App\Modules\Registrar\Enums\ClassSchedule as ClassScheduleEnum;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Registrar\Services\ProspectusService;
use App\Modules\Students\Models\Student;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use App\Support\Forms\YearSemesterPicker;

/**
 * Student ID + school year / term picker shared by the change-of-subjects pages.
 * Fills from ?student= and ?enrollment= so the pages can link to each other.
 */
trait PicksStudentEnrollment
{
    /** @var array<string, mixed> */
    public ?array $data = [];

    protected function pickerDefaults(): array
    {
        $enrollment = request()->integer('enrollment') ? Enrollment::query()->find(request()->integer('enrollment')) : null;
        $studentId = $enrollment?->student_id ?? (request()->integer('student') ?: null);

        return [
            'student_id' => $studentId,
            'enrollment_id' => $enrollment?->id ?? ($studentId ? $this->latestEnrollmentId($studentId) : null),
            'approved_on' => today()->toDateString(),
        ];
    }

    private function latestEnrollmentId(int $studentId): ?int
    {
        return Enrollment::query()->where('student_id', $studentId)->whereIn('status', $this->pickerEnrollmentStatuses())->latest('id')->value('id');
    }

    /** @return list<EnrollmentStatus> */
    protected function pickerEnrollmentStatuses(): array
    {
        return [EnrollmentStatus::Enrolled];
    }

    /** Per-request cache (private properties are not kept between Livewire requests). */
    private array $memo = [];

    /** Cache a value for the rest of this request. */
    protected function remember(string $key, callable $make): mixed
    {
        return array_key_exists($key, $this->memo) ? $this->memo[$key] : ($this->memo[$key] = $make());
    }

    protected function forget(): void
    {
        $this->memo = [];
    }

    public function enrollment(): ?Enrollment
    {
        $id = $this->data['enrollment_id'] ?? null;
        $student = $this->data['student_id'] ?? 0;

        return $this->remember("enrollment:{$id}:{$student}", fn () => $id ? Enrollment::query()->with(['student', 'term', 'gradeLevel', 'program', 'curriculum', 'section'])
            ->where('student_id', $student)->find($id) : null);
    }

    /** @return array<int, mixed> */
    protected function pickerComponents(): array
    {
        return [
            Select::make('student_id')
                ->label('Student ID')
                ->placeholder('Search by student ID or name')
                ->searchable()
                ->live()
                ->getSearchResultsUsing(fn (string $search) => Student::query()
                    ->where(fn ($query) => $query->where('student_no', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%"))
                    ->whereHas('enrollments')
                    ->orderBy('last_name')->limit(20)->get()
                    ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
                ->afterStateUpdated(function (Set $set, Get $get, $state) {
                    $id = $state ? $this->latestEnrollmentId((int) $state) : null;
                    $set('enrollment_id', $id);
                    $set(YearSemesterPicker::yearField('enrollment_id'), YearSemesterPicker::yearOf($this->enrollmentItems()($get), $id));
                    $this->afterPick();
                }),
            ...YearSemesterPicker::tap(YearSemesterPicker::make('enrollment_id', $this->enrollmentItems()),
                fn (Select $semester) => $semester
                    ->live()
                    ->afterStateUpdated(fn () => $this->afterPick())),
        ];
    }

    /** The student's enrollments as school year + semester items. */
    private function enrollmentItems(): \Closure
    {
        return YearSemesterPicker::enrollments(fn () => Enrollment::query()->with('term.schoolYear')
            ->where('student_id', $this->data['student_id'] ?? 0)
            ->whereIn('status', $this->pickerEnrollmentStatuses())
            ->get());
    }

    /** Called when the student or the semester changes. */
    protected function afterPick(): void
    {
        $this->forget();
        if (method_exists($this, 'resetTable')) {
            $this->resetTable();
        }
    }

    /** @return array<int, mixed> */
    protected function studentEntries(): array
    {
        $e = $this->enrollment();
        if (! $e) {
            return [];
        }

        $service = app(ChangeOfSubjectsService::class);
        $course = $e->program
            ? mb_strtoupper($e->program->name)
                .($e->curriculum?->major ? ' MAJOR IN '.mb_strtoupper($e->curriculum->major) : '')
                .($e->curriculum?->class_schedule === ClassScheduleEnum::Evening && ! str_contains(mb_strtoupper($e->program->name), 'EVENING') ? ' (EVENING PROGRAM)' : '')
            : null;
        $max = $service->maxUnits($e);
        $entry = fn (string $name, string $label, mixed $state) => TextEntry::make($name)->label($label)->state($state)->placeholder('-');

        return [
            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                $entry('s_name', 'Student name', mb_strtoupper($e->student->full_name))->weight('bold'),
                $entry('s_course', 'Course / major', $course)->columnSpan(['lg' => 2]),
                $entry('s_level', 'Year level', ProspectusService::yearLabel($e->gradeLevel)),
                $entry('s_section', 'Section', $e->section?->name),
                $entry('s_status', 'Status', $e->student->regularity)->badge(),
                $entry('s_load_type', 'Load', $e->load_type)->badge(),
                $entry('s_max', 'Maximum units the student can take', $max !== null ? number_format($max, 1) : 'No limit')
                    ->helperText($e->max_units !== null ? 'Overload approved (Override student load)' : null),
                $entry('s_load', 'Total student load', number_format($service->load($e), 1))->weight('bold'),
            ]),
        ];
    }
}
