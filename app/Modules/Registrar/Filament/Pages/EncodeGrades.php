<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Support\Filament\InSidebarSection;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Grades > Grade Sheets: encode one grading period for one subject of one section, the whole class at once, then
 * submit the grade sheet for the registrar's verification (Grade Sheets Verification). A submitted or verified sheet
 * can't be changed here. As on the faculty portal, only the instructor assigned to the class (Class programs) encodes
 * and submits it; a teacher sees only their own classes, the registrar sees every class read-only.
 */
class EncodeGrades extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static ?string $navigationParentItem = 'Grades';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Grade Sheets';

    protected static ?string $title = 'Grade Sheets';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /**
     * @var array<int, array{student: string, student_no: string, name: string, course: ?string, level: ?string, credits: ?string, final: ?string, remark: ?string, remark_color: string, original: ?float}> enrollment_subject_id => row
     */
    public array $rows = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.grades');
    }

    /**
     * The levels encoded separately: chosen first, they decide the terms, sections and grading scale offered.
     *
     * @var array<string, array{label: string, departments: array<int, Department>}>
     */
    public const LEVELS = [
        'college' => ['label' => 'College', 'departments' => [Department::College]],
        'senior_high' => ['label' => 'Senior High School', 'departments' => [Department::SeniorHigh]],
        'basic' => ['label' => 'Pre-Nursery to Grade 10', 'departments' => [Department::Preschool, Department::Elementary, Department::JuniorHigh]],
    ];

    public function mount(): void
    {
        $level = request()->query('level');
        $level = is_string($level) && isset(self::LEVELS[$level]) ? $level : null;

        $this->form->fill(['level' => $level, 'term_id' => $this->defaultTermId($level)]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                SchemaSection::make('Class and grading period')
                    ->extraAttributes(['class' => 'faculty-selection faculty-grade-filters'])
                    ->schema([
                        ToggleButtons::make('level')
                            ->label('Encode grades for')
                            ->options(collect(self::LEVELS)->map(fn (array $level) => $level['label'])->all())
                            ->inline()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($state) => $this->chooseLevel($state)),
                        Grid::make(['default' => 1, 'md' => 3])
                            ->visible(fn (Get $get) => filled($get('level')))
                            ->schema([
                                ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms(
                                    filter: fn (Term $term, Get $get) => $this->levelAccepts($get('level'), $term))),
                                    fn (Select $term) => $term
                                        ->label(fn (Get $get) => $get('level') === 'basic' ? 'Term' : 'Semester')
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(fn () => $this->resetFrom('term_id'))),
                                Select::make('section_id')
                                    ->label('Section Handled')
                                    ->options(fn (Get $get) => $this->sectionOptions($get('term_id'), $get('level')))
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn () => $this->resetFrom('section_id')),
                                // College: 1st or 2nd Term of the semester (subjects run in one of them).
                                Select::make('subject_term')
                                    ->label('Term')
                                    ->options(SubjectTerm::class)
                                    ->placeholder('Both terms')
                                    ->visible(fn (Get $get) => $this->usesSubjectTerms($get('term_id'), $get('section_id')))
                                    ->live()
                                    ->afterStateUpdated(fn () => $this->resetFrom('subject_term')),
                                Select::make('subject_id')
                                    ->label('Subject Handled')
                                    ->placeholder('Select a subject')
                                    ->columnSpan(['md' => 2])
                                    ->options(fn (Get $get) => $this->subjectOptions($get('term_id'), $get('section_id'), $get('subject_term')))
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn () => $this->loadRows()),
                                Select::make('period')
                                    ->label('Grades for')
                                    ->options(fn (Get $get) => $this->periodOptions($get('section_id')))
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn () => $this->loadRows()),
                            ]),
                    ]),

                // The faculty portal's class panel and student grade roster.
                View::make('registrar::grades.class-details')
                    ->visible(fn () => $this->rows !== [])
                    ->viewData(fn () => [
                        'schedules' => app(GradeSheetService::class)->classSchedules($this->data['term_id'], $this->data['section_id'], $this->data['subject_id']),
                        'section' => $this->section(),
                        'subject' => Subject::find($this->data['subject_id']),
                    ]),
                View::make('registrar::grades.sheet-roster')
                    ->visible(fn () => $this->rows !== [])
                    ->viewData(fn () => [
                        'rows' => $this->rows,
                        'period' => $this->periodOptions($this->data['section_id'] ?? null)[$this->data['period'] ?? ''] ?? 'Period Grade',
                        'canEncode' => $this->canEncode(),
                        'step' => $this->usesPoints() ? 0.25 : ($this->section()?->gradeLevel->department->usesPointScale() ? 0.01 : 1),
                        'note' => trim($this->scaleHint().' '.$this->sheetNote()),
                    ]),
                TextInput::make('change_reason')
                    ->label('Reason for changing recorded grades')
                    ->helperText('Required only if you change a grade that was already recorded. Saved to the audit log.')
                    ->maxLength(255)
                    ->visible(fn () => $this->rows !== [] && $this->canEncode()),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Save grades')
                            ->submit('save')
                            ->visible(fn () => $this->rows !== [] && $this->canEncode()),
                    ]),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('submitSheet')
                ->label('Submit for verification')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('The registrar checks and verifies the grades before students see them. Once submitted, the grades can only be changed if the registrar returns the sheet.')
                ->visible(fn () => $this->rows !== [] && $this->sheet() !== null && $this->canEncode())
                ->action(function () {
                    try {
                        app(GradeSheetService::class)->assertTeaches(auth()->user(), $this->sheet());
                        app(GradeSheetService::class)->submit($this->sheet(), auth()->user());
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Not submitted')->body(collect($e->errors())->flatten()->first())->send();

                        return;
                    }
                    Notification::make()->success()->title('Grade sheet submitted for verification')->send();
                }),
        ];
    }

    public function save(GradingService $grading): void
    {
        if (! $this->teachesClass()) {
            Notification::make()->danger()->title('Only the instructor assigned to this class can encode its grades')->send();

            return;
        }
        // The roster's inputs are bound straight to data.grades (not form fields).
        $grades = is_array($this->data['grades'] ?? null) ? $this->data['grades'] : [];
        $state = $this->form->getState();

        $changed = collect($this->rows)
            ->map(fn (array $row, int $id) => ['id' => $id, 'new' => $grades[$id] ?? null, 'original' => $row['original']])
            ->filter(fn (array $r) => filled($r['new']) && ($r['original'] === null || (float) $r['new'] !== $r['original']));

        if ($changed->isEmpty()) {
            Notification::make()->title('No grades to save')->warning()->send();

            return;
        }

        $reason = trim((string) ($state['change_reason'] ?? ''));
        if ($reason === '' && $changed->contains(fn (array $r) => $r['original'] !== null)) {
            throw ValidationException::withMessages(['data.change_reason' => 'A reason is required to change grades that were already recorded.']);
        }

        DB::transaction(function () use ($changed, $grading, $state, $reason) {
            $subjects = EnrollmentSubject::query()->with(['enrollment.gradeLevel', 'subject', 'grades'])
                ->findMany($changed->pluck('id'))->keyBy('id');

            foreach ($changed as $row) {
                try {
                    $grading->encode($subjects[$row['id']], $state['period'], $row['new'], auth()->user(), $reason ?: null);
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages(["data.grades.{$row['id']}" => collect($e->errors())->flatten()->first()]);
                }
            }
        });

        Notification::make()->success()->title("Saved {$changed->count()} grade(s)")->send();
        $this->loadRows();
    }

    public function loadRows(): void
    {
        $this->rows = [];
        $termId = $this->data['term_id'] ?? null;
        $sectionId = $this->data['section_id'] ?? null;
        $subjectId = $this->data['subject_id'] ?? null;
        $period = $this->data['period'] ?? null;

        if (! $termId || ! $sectionId || ! $subjectId || ! $period) {
            return;
        }

        $subjects = EnrollmentSubject::query()
            ->select('enrollment_subjects.*')
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_subjects.enrollment_id')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('enrollments.term_id', $termId)
            ->where(fn ($q) => $q->where('enrollment_subjects.section_id', $sectionId)
                ->orWhere(fn ($q) => $q->whereNull('enrollment_subjects.section_id')->where('enrollments.section_id', $sectionId)))
            ->where('enrollments.status', EnrollmentStatus::Enrolled)
            ->whereNull('enrollments.deleted_at')
            ->where('enrollment_subjects.subject_id', $subjectId)
            ->where(fn ($q) => $q->whereNull('enrollment_subjects.remark')->orWhereNotIn('enrollment_subjects.remark', SubjectRemark::dropped()))
            ->orderByDesc('students.sex')
            ->orderBy('students.last_name')
            ->orderBy('students.first_name')
            ->with(['enrollment.student', 'enrollment.program', 'enrollment.gradeLevel', 'subject', 'grades' => fn ($q) => $q->where('period', $period)])
            ->get();

        $grades = [];
        foreach ($subjects as $es) {
            $original = $es->grades->first()?->grade;
            $student = $es->enrollment->student;
            $this->rows[$es->id] = [
                'student' => "{$student->full_name} ({$student->student_no})",
                'student_no' => $student->student_no,
                'name' => $student->full_name,
                'course' => $es->enrollment->program?->code,
                'level' => $es->enrollment->gradeLevel?->name,
                'credits' => $es->final_grade === null ? null : number_format($es->remark === SubjectRemark::Passed ? $es->unitsEnrolled() : 0, 1),
                'final' => $es->final_grade,
                'remark' => $es->remark?->getLabel(),
                'remark_color' => $es->remark?->getColor() ?? 'gray',
                'original' => $original !== null ? (float) $original : null,
            ];
            $grades[$es->id] = $original !== null ? (float) $original : null;
        }

        $this->data['grades'] = $grades;
        $this->data['change_reason'] = null;

        if ($this->rows === []) {
            Notification::make()->title('No enrolled students take this subject in this section')->warning()->send();
        }
    }

    private function resetFrom(string $field): void
    {
        $order = ['term_id', 'section_id', 'subject_term', 'subject_id', 'period'];
        foreach (array_slice($order, array_search($field, $order, true) + 1) as $later) {
            $this->data[$later] = null;
        }
        $this->rows = [];
    }

    /** A new level starts over: its current term, no section, subject or grades yet. */
    private function chooseLevel(mixed $level): void
    {
        $termId = $this->defaultTermId(is_string($level) ? $level : null);
        $this->data['term_id'] = $termId;
        $this->data[YearSemesterPicker::yearField('term_id')] = $termId ? Term::with('schoolYear')->find($termId)?->schoolYear->name : null;
        $this->resetFrom('term_id');
    }

    /** @return array<int, Department> */
    private function departmentsOf(mixed $level): array
    {
        return self::LEVELS[$level]['departments'] ?? [];
    }

    /** College and Senior High encode per semester; Pre-Nursery to Grade 10 per school year. */
    private function levelAccepts(mixed $level, Term $term): bool
    {
        $departments = $this->departmentsOf($level);

        return $departments !== [] && $departments[0]->acceptsTerm($term->type);
    }

    /** The open term of the current school year that the level encodes in. */
    private function defaultTermId(?string $level): ?int
    {
        if ($level === null) {
            return null;
        }

        // The current semester (College) or the current school year's Full year (Pre-Nursery to Grade 10, Senior High).
        $default = Term::defaultFor($this->departmentsOf($level)[0] ?? null);
        if ($default && $this->levelAccepts($level, $default)) {
            return $default->id;
        }

        return Term::query()->where('enrollment_open', true)
            ->whereHas('schoolYear', fn ($q) => $q->where('is_current', true))
            ->get()
            ->first(fn (Term $term) => $this->levelAccepts($level, $term))?->id;
    }

    /** @return Collection<int, string> */
    private function sectionOptions(?string $termId, mixed $level = null): Collection
    {
        $term = $termId ? Term::find($termId) : null;
        if (! $term || $this->departmentsOf($level) === []) {
            return collect();
        }

        $sheets = app(GradeSheetService::class);

        return Section::query()
            ->with('gradeLevel')
            ->where('school_year_id', $term->school_year_id)
            ->whereHas('gradeLevel', fn ($q) => $q->whereIn('department', $this->departmentsOf($level)))
            ->unless($sheets->seesAllClasses(auth()->user()), fn ($q) => $q->whereIn('id', $sheets->classesFor(auth()->user(), $term->id)->select('section_id')))
            ->where(fn ($q) => $q->whereHas('enrollments', fn ($q) => $q->where('term_id', $term->id))
                ->orWhereIn('id', EnrollmentSubject::query()->whereNotNull('section_id')
                    ->whereHas('enrollment', fn ($e) => $e->where('term_id', $term->id))->select('section_id')))
            ->get()
            ->sortBy(fn (Section $s) => [$s->gradeLevel->sort_order, $s->name])
            ->mapWithKeys(fn (Section $s) => [$s->id => $s->label]);
    }

    private function usesSubjectTerms(mixed $termId, mixed $sectionId): bool
    {
        $term = $termId ? Term::find($termId) : null;
        $section = $sectionId ? Section::with('gradeLevel')->find($sectionId) : null;

        return $term && $section && SubjectTerm::appliesTo($section->gradeLevel->department, $term->type);
    }

    /** @return Collection<int, string> */
    private function subjectOptions(?string $termId, ?string $sectionId, mixed $subjectTerm = null): Collection
    {
        if (! $termId || ! $sectionId) {
            return collect();
        }

        $subjectTerm = $subjectTerm instanceof SubjectTerm ? $subjectTerm->value : $subjectTerm;

        $sheets = app(GradeSheetService::class);

        return Subject::query()
            ->unless($sheets->seesAllClasses(auth()->user()), fn ($q) => $q->whereIn('id', $sheets->classesFor(auth()->user(), $termId)
                ->where('section_id', $sectionId)->select('subject_id')))
            ->whereIn('id', EnrollmentSubject::query()
                ->join('enrollments', 'enrollments.id', '=', 'enrollment_subjects.enrollment_id')
                ->where('enrollments.term_id', $termId)
                ->where(fn ($q) => $q->where('enrollment_subjects.section_id', $sectionId)
                    ->orWhere(fn ($q) => $q->whereNull('enrollment_subjects.section_id')->where('enrollments.section_id', $sectionId)))
                ->when(filled($subjectTerm), fn ($q) => $q->where('enrollment_subjects.term', $subjectTerm))
                ->select('enrollment_subjects.subject_id'))
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"]);
    }

    /** @return array<string, string> */
    private function periodOptions(?string $sectionId): array
    {
        $section = $sectionId ? Section::with('gradeLevel')->find($sectionId) : null;

        return $section ? app(GradingService::class)->periods($section->gradeLevel->department, $section->school_year_id) : [];
    }

    /** The grade sheet of the chosen class and period, once a grade is encoded. */
    private function sheet(): ?GradeSheet
    {
        $termId = $this->data['term_id'] ?? null;
        $sectionId = $this->data['section_id'] ?? null;
        $subjectId = $this->data['subject_id'] ?? null;
        $period = $this->data['period'] ?? null;

        return $termId && $sectionId && $subjectId && $period
            ? GradeSheet::query()->where(['term_id' => $termId, 'section_id' => $sectionId, 'subject_id' => $subjectId, 'period' => $period])->first()
            : null;
    }

    /** The signed-in user is the class's assigned instructor (Class programs). */
    private function teachesClass(): bool
    {
        return app(GradeSheetService::class)->teaches(auth()->user(), $this->data['term_id'] ?? null, $this->data['section_id'] ?? null, $this->data['subject_id'] ?? null);
    }

    /** The assigned instructor, while the sheet is not submitted or verified. */
    private function canEncode(): bool
    {
        return $this->teachesClass() && ! ($this->sheet()?->status->isLocked() ?? false);
    }

    private function sheetNote(): string
    {
        $sheet = $this->sheet();
        if (! $this->teachesClass()) {
            return 'View only: the instructor assigned to this class on Class programs encodes and submits its grades.';
        }

        return match ($sheet?->status) {
            null => '',
            GradeSheetStatus::Submitted => 'Submitted for verification: the registrar has to return it before grades can be changed.',
            GradeSheetStatus::Verified => 'Verified by the registrar: changes go through Grades > Grade Modification.',
            GradeSheetStatus::Returned => "Returned by the registrar: {$sheet->return_reason}",
            default => 'Encoded: submit it for verification when the whole class is graded.',
        };
    }

    private function section(): ?Section
    {
        return ($id = $this->data['section_id'] ?? null) ? Section::with('gradeLevel')->find($id) : null;
    }

    /** College with the point grade typed directly (the school year's grading setup). */
    private function usesPoints(): bool
    {
        $section = $this->section();

        return $section !== null && app(GradingService::class)->entersPoints($section->gradeLevel->department, $section->school_year_id);
    }

    private function scaleHint(): string
    {
        $section = $this->section();

        return $section ? app(GradingService::class)->scaleHint($section->gradeLevel->department, $section->school_year_id) : '';
    }
}
