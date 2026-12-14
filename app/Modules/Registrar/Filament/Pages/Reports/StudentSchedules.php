<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\ClassSchedule as CurriculumClass;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ChangeOfSubjectsService;
use App\Modules\Students\Models\Student;
use App\Support\Filament\InSidebarSection;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Enrollment > Reports > Students' Schedules, like the old system's STUDENT'S SCHEDULE PAGE: pick the school year, term
 * and a student (by ID or name) to see their name, year, course / major and the subjects of that term's enrollment
 * (dropped ones left out) with schedule, section and room, lecture / laboratory units and units taken, the total load
 * units, and the instructor when Show Instructor detail is ticked. Print gives the schedule as a PDF.
 */
class StudentSchedules extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport {
        getHeaderActions as printHeaderActions;
    }

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = "Students' Schedules";

    protected static ?string $title = "Students' schedules";

    protected static ?string $slug = 'reports/student-schedules';

    protected string $view = 'registrar::student-schedules';

    #[Url(as: 'student')]
    public ?int $studentId = null;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $term = Term::current();
        $this->form->fill([
            'school_year_id' => $term?->school_year_id ?? SchoolYear::current()?->id,
            'term_type' => $term?->type?->value ?? TermType::FirstSemester->value,
            'show_instructor' => false,
            'student_id' => $this->studentId,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('school_year_id')->label('School Year')->required()->live()
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all()),
                    Select::make('term_type')->label('Term')->required()->live()->selectablePlaceholder(false)
                        ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all()),
                    Checkbox::make('show_instructor')->label('Show Instructor detail')->live()->inline(false),
                ]),
                Select::make('student_id')->label('Student ID')
                    ->placeholder('Search by student ID or name')
                    ->searchable()
                    ->live()
                    ->getSearchResultsUsing(fn (string $search) => Student::query()
                        ->where(fn (Builder $q) => $q->where('student_no', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")->orWhere('first_name', 'like', "%{$search}%"))
                        ->orderBy('last_name')->limit(20)->get()
                        ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                    ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
                    ->afterStateUpdated(fn ($state) => $this->studentId = $state ? (int) $state : null),
            ]),
        ]);
    }

    /** The student's enrollment for the chosen school year and term (withdrawn ones left out). */
    public function enrollment(): ?Enrollment
    {
        if (! $this->studentId) {
            return null;
        }

        return Enrollment::query()->with(['student', 'gradeLevel', 'program', 'curriculum', 'section', 'term.schoolYear'])
            ->where('student_id', $this->studentId)
            ->where('status', '!=', EnrollmentStatus::Withdrawn->value)
            ->whereHas('term', fn (Builder $t) => $t->where('school_year_id', $this->data['school_year_id'] ?? null)
                ->where('type', $this->data['term_type'] ?? null))
            ->latest('id')->first();
    }

    /**
     * The schedule rows of the enrollment and the total load units.
     *
     * @return array{rows: list<array<string, mixed>>, total: float}
     */
    public function schedule(Enrollment $enrollment): array
    {
        $service = app(ChangeOfSubjectsService::class);
        $rows = $service->active($enrollment)->load('subject')->map(function (EnrollmentSubject $line) use ($service, $enrollment) {
            $meetings = $service->schedules($enrollment, $line->subject_id, $line->effectiveSectionId())->load('instructor');
            $subject = $line->subject;
            $section = $line->section?->name ?? $enrollment->section?->name;

            return [
                'code' => $subject->code,
                'title' => $subject->name,
                'schedule' => $meetings->map(fn (ClassSchedule $s) => $s->schedule_text)->filter()->implode('; ') ?: 'Not scheduled',
                'section_room' => ($section ?? '-').'/'.($meetings->map(fn (ClassSchedule $s) => $s->room?->code)->filter()->unique()->implode(', ') ?: 'TBA'),
                'instructor' => $meetings->map(fn (ClassSchedule $s) => $s->instructor?->full_name)->filter()->unique()->implode(', ') ?: 'TBA',
                'lec' => $line->part === 'lab' ? 0.0 : (float) $subject->lec_units,
                'lab' => $line->part === 'lec' ? 0.0 : (float) $subject->lab_units,
                'units' => $line->unitsEnrolled(),
            ];
        })->values()->all();

        return ['rows' => $rows, 'total' => (float) array_sum(array_column($rows, 'units'))];
    }

    /** "REGUA, JHIAN CARLO P." */
    public static function studentName(Student $student): string
    {
        $middle = $student->middle_name ? ' '.mb_substr($student->middle_name, 0, 1).'.' : '';

        return mb_strtoupper("{$student->last_name}, {$student->first_name}{$middle}".($student->suffix ? " {$student->suffix}" : ''));
    }

    /** "BSIT", "BSIT - EP" for an evening curriculum, with the major when there is one. */
    public static function course(Enrollment $enrollment): string
    {
        $code = $enrollment->program?->code ?? $enrollment->gradeLevel?->department?->getLabel() ?? '-';
        $code .= $enrollment->curriculum?->class_schedule === CurriculumClass::Evening ? ' - EP' : '';

        return $enrollment->curriculum?->major ? "{$code} / ".mb_strtoupper($enrollment->curriculum->major) : $code;
    }

    /** "1" for 1st Year, "11" for Grade 11. */
    public static function year(Enrollment $enrollment): string
    {
        $name = (string) $enrollment->gradeLevel?->name;

        return preg_match('/\d+/', $name, $m) ? $m[0] : $name;
    }

    protected function getHeaderActions(): array
    {
        return collect($this->printHeaderActions())
            ->each(fn ($action) => $action->visible(fn () => $this->enrollment() !== null))->all();
    }

    /** @return array<string, mixed> */
    protected function printPayload(): array
    {
        $enrollment = $this->enrollment();
        $schedule = $enrollment ? $this->schedule($enrollment) : ['rows' => [], 'total' => 0.0];
        $instructor = (bool) ($this->data['show_instructor'] ?? false);
        $units = fn ($u) => number_format((float) $u, 1);

        return [
            'subtitle' => $enrollment ? collect([
                'Student Name: '.self::studentName($enrollment->student).' ('.$enrollment->student->student_no.')',
                'Course/Major: '.self::course($enrollment),
                'Year: '.self::year($enrollment),
                $enrollment->term->name,
            ])->implode(' · ') : '',
            'landscape' => true,
            'columns' => ['Subject Code', 'Subject Title', 'Schedule', 'Section & Room #', ...($instructor ? ['Instructor'] : []), 'Lec. Units', 'Lab. Units', 'Units Taken'],
            'rows' => [
                ...collect($schedule['rows'])->map(fn (array $row) => ['group' => null, 'cells' => [
                    $row['code'], $row['title'], $row['schedule'], $row['section_room'], ...($instructor ? [$row['instructor']] : []),
                    $units($row['lec']), $units($row['lab']), $units($row['units']),
                ]])->all(),
                ['group' => null, 'cells' => ['', 'TOTAL LOAD UNITS', '', '', ...($instructor ? [''] : []), '', '', $units($schedule['total'])]],
            ],
        ];
    }
}
