<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Support\Filament\InSidebarSection;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Grades > Grade Sheets: the faculty portal's Grade Sheets page (Class and grading period, the class panel and the
 * student grade roster), after first choosing the level the grades are for (College, Senior High or Pre-Nursery to
 * Grade 10). The instructor assigned to the class (Class programs) types the period's grades in the roster and
 * presses Save; once every student has a grade for every period (INC counts), Save also submits the class, all
 * periods together, for the registrar's verification (Grade Sheets Verification). A teacher sees only their own
 * classes, the registrar sees every class read-only. A submitted or verified class can't be changed here.
 */
class EncodeGrades extends Page implements HasTable
{
    use InSidebarSection;
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static ?string $navigationParentItem = 'Grades';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Grade Sheets';

    protected static ?string $title = 'Grade Sheets';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<int|string, mixed> the roster's grade inputs for the chosen period, by subject line id */
    public array $grades = [];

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
        $termId = $this->defaultTermId($level);

        $this->form->fill([
            'level' => $level,
            'school_year_id' => $termId ? Term::find($termId)?->school_year_id : SchoolYear::current()?->id,
            'term_id' => $termId,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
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
                            Select::make('school_year_id')->label('School Year')->required()->live()
                                ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                                ->afterStateUpdated(function () {
                                    $this->data['term_id'] = null;
                                    $this->resetFrom('term_id');
                                }),
                            Select::make('term_id')->label('Semester')->required()->live()
                                ->options(fn (Get $get) => $this->termOptions($get('school_year_id'), $get('level')))
                                ->disabled(fn (Get $get) => blank($get('school_year_id')))
                                ->afterStateUpdated(fn () => $this->resetFrom('term_id')),
                            Select::make('section_id')->label('Section Handled')->required()->live()->searchable()
                                ->options(fn (Get $get) => $this->sectionOptions($get('term_id'), $get('level')))
                                ->disabled(fn (Get $get) => blank($get('term_id')))
                                ->afterStateUpdated(fn () => $this->resetFrom('section_id')),
                            Select::make('subject_id')->label('Subject Handled')->required()->live()->searchable()
                                ->placeholder('Select a subject')
                                ->columnSpan(['md' => 2])
                                ->options(fn (Get $get) => $this->subjectOptions($get('term_id'), $get('section_id')))
                                ->disabled(fn (Get $get) => blank($get('section_id')))
                                ->afterStateUpdated(fn () => $this->chooseSubject()),
                            Select::make('period')->label('Grades for')->required()->live()
                                ->options(fn (Get $get) => $this->periodOptions($get('section_id')))
                                ->disabled(fn (Get $get) => blank($get('subject_id')))
                                ->afterStateUpdated(function () {
                                    $this->fillGrades();
                                    $this->resetTable();
                                }),
                            Text::make('You have no assigned classes for this school year and semester.')
                                ->columnSpanFull()
                                ->visible(fn (Get $get) => filled($get('term_id')) && $this->sectionOptions($get('term_id'), $get('level'))->isEmpty()),
                        ]),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            View::make('registrar::grades.class-details')
                ->visible(fn () => $this->classChosen())
                ->viewData(fn () => [
                    'schedules' => app(GradeSheetService::class)->classSchedules($this->data['term_id'], $this->data['section_id'], $this->data['subject_id']),
                    'section' => $this->section(),
                    'subject' => Subject::find($this->data['subject_id']),
                ]),
            Group::make([EmbeddedTable::make()])
                ->extraAttributes(['class' => 'faculty-grade-roster'])
                ->visible(fn () => $this->classChosen() && $this->selectedPeriod() !== null),
        ]);
    }

    /** The faculty portal's "Student grade roster". */
    public function table(Table $table): Table
    {
        return $table->query(fn () => $this->rosterQuery())
            ->heading('Student grade roster')
            ->description(fn () => trim($this->scaleHint().' '.$this->sheetNote()) ?: null)
            ->emptyStateHeading('No students in this class')
            ->paginated([15, 30, 45, 100])->defaultPaginationPageOption(45)
            ->striped()
            ->columns([
                TextColumn::make('number')->label('No.')->rowIndex(),
                TextColumn::make('enrollment.student.student_no')->label('Student ID'),
                TextColumn::make('enrollment.student.full_name')->label('Student Name')->wrap(),
                TextColumn::make('enrollment.program.code')->label('Course')->placeholder('—'),
                TextColumn::make('enrollment.gradeLevel.name')->label('Year / Grade'),
                TextColumn::make('credits')->label('Credit Earned')->alignEnd()->placeholder('—')
                    ->state(fn (EnrollmentSubject $record): ?string => $record->final_grade === null ? null
                        : number_format($record->remark === SubjectRemark::Passed ? $record->unitsEnrolled() : 0, 1)),
                ViewColumn::make('period_grade')->label(fn (): string => $this->periodOptions($this->data['section_id'] ?? null)[$this->selectedPeriod()] ?? 'Period Grade')
                    ->view('registrar::grades.grade-input')
                    ->viewData(fn (): array => ['editable' => $this->canEncode(), 'period' => $this->selectedPeriod() ?? '', 'step' => $this->gradeStep()])
                    ->alignEnd(),
                TextColumn::make('final_grade')->label('Final Grade')->alignEnd()->placeholder('—'),
                TextColumn::make('remark')->label('Remarks')->badge()->placeholder('—'),
            ])
            ->headerActions([$this->saveAction()]);
    }

    /**
     * Save the grades typed in the roster. A changed recorded grade asks for the reason (audit log). When the save
     * completes every period of every student, it also submits the class for verification, so that is confirmed first.
     */
    private function saveAction(): Action
    {
        return Action::make('saveGrades')
            ->label('Save')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->visible(fn (): bool => $this->canEncode() && $this->selectedPeriod() !== null)
            ->modalHidden(fn (): bool => ! $this->changesRecordedGrades() && ! $this->completesClass())
            ->modalHeading('Save grades')
            ->modalDescription(fn (): ?string => $this->completesClass()
                ? 'Every student will have grades for every period, so saving also submits the class to the registrar for verification. You can still correct grades until the registrar verifies them.'
                : null)
            ->modalSubmitActionLabel('Save')
            ->schema(fn (): array => $this->changesRecordedGrades() ? [
                TextInput::make('change_reason')->label('Reason for changing recorded grades')->required()->trim()->maxLength(255)
                    ->helperText('Saved to the audit log.'),
            ] : [])
            ->action(fn (array $data) => $this->saveGrades($data['change_reason'] ?? null));
    }

    /** The grades typed for the chosen period: saved together, then the class is submitted once it is complete. */
    public function saveGrades(?string $reason = null): void
    {
        $period = $this->selectedPeriod();
        abort_unless($period !== null && $this->teachesClass(), 403);
        $this->resetErrorBag();

        try {
            DB::transaction(function () use ($period, $reason): void {
                foreach ($this->rosterQuery()->get() as $line) {
                    $value = trim((string) ($this->grades[$line->id] ?? ''));
                    $old = $line->gradeFor($period)?->grade;
                    if ($value === '' || ($old !== null && (float) $old === (float) $value)) {
                        continue;
                    }
                    try {
                        app(GradingService::class)->encode($line, $period, $value, auth()->user(), $old !== null ? $reason : null);
                    } catch (ValidationException $e) {
                        throw ValidationException::withMessages(["grades.{$line->id}" => "{$line->enrollment->student->full_name}: ".collect($e->errors())->flatten()->first()]);
                    }
                }
            });
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator?->errors() ?? $e->errors());
            Notification::make()->danger()->title('Grades not saved')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }

        $this->fillGrades();
        $this->flushCachedTableRecords();
        $sheets = app(GradeSheetService::class);
        $sheet = $this->classSheet();
        $missing = $sheet ? $sheets->missingPeriodGrades($sheet) : [];
        if ($sheet === null || $missing !== []) {
            Notification::make()->success()->title('Grades saved')
                ->body($missing ? 'Still to encode: '.collect($missing)->map(fn (int $count, string $label) => "{$label} ({$count})")->implode(', ').'. The class goes to the registrar once every period is complete.' : null)
                ->send();

            return;
        }
        if ($sheets->classStatus($sheet) === GradeSheetStatus::Submitted) {
            Notification::make()->success()->title('Grades saved')->body('The class is with the registrar for verification.')->send();

            return;
        }

        try {
            $sheets->submit($sheet, auth()->user());
        } catch (ValidationException $e) {
            Notification::make()->warning()->title('Grades saved, not submitted')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title('Grades saved and submitted for verification')->send();
    }

    /** Load the roster's inputs with the saved grades of the chosen period. */
    private function fillGrades(): void
    {
        $period = $this->selectedPeriod();
        $this->grades = $period === null ? [] : $this->rosterQuery()->get()
            ->mapWithKeys(fn (EnrollmentSubject $line) => [$line->id => ($g = $line->gradeFor($period)?->grade) !== null ? GradingService::number((float) $g) : ''])
            ->all();
        $this->resetErrorBag();
    }

    /** A recorded grade of the period was changed in the roster (it needs a reason). */
    private function changesRecordedGrades(): bool
    {
        $period = $this->selectedPeriod() ?? '';

        return $this->rosterQuery()->get()->contains(function (EnrollmentSubject $line) use ($period): bool {
            $old = $line->gradeFor($period)?->grade;
            $value = trim((string) ($this->grades[$line->id] ?? ''));

            return $old !== null && $value !== '' && (float) $old !== (float) $value;
        });
    }

    /** Saving the typed grades leaves no period of any student without a grade. */
    private function completesClass(): bool
    {
        if (! $this->classChosen() || ($period = $this->selectedPeriod()) === null) {
            return false;
        }
        $sheet = new GradeSheet(['term_id' => $this->data['term_id'], 'section_id' => $this->data['section_id'], 'subject_id' => $this->data['subject_id'], 'period' => $period]);
        $sheets = app(GradeSheetService::class);

        return $this->classStatus() !== GradeSheetStatus::Submitted
            && $sheets->lines($sheet)->isNotEmpty() && $sheets->missingPeriodGrades($sheet, $this->grades, $period) === [];
    }

    /**
     * The class's students: their own section for the subject (irregular students), else their enrollment's; boys
     * first, then by name (DepEd order).
     *
     * @return Builder<EnrollmentSubject>
     */
    private function rosterQuery(): Builder
    {
        if (! $this->classChosen() || $this->selectedPeriod() === null) {
            return EnrollmentSubject::query()->whereKey(0);
        }

        return EnrollmentSubject::query()
            ->select('enrollment_subjects.*')
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_subjects.enrollment_id')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('enrollments.term_id', $this->data['term_id'])
            ->whereRaw('COALESCE(enrollment_subjects.section_id, enrollments.section_id) = ?', [(int) $this->data['section_id']])
            ->where('enrollments.status', EnrollmentStatus::Enrolled)
            ->whereNull('enrollments.deleted_at')
            ->where('enrollment_subjects.subject_id', $this->data['subject_id'])
            ->where(fn ($q) => $q->whereNull('enrollment_subjects.remark')->orWhereNotIn('enrollment_subjects.remark', SubjectRemark::dropped()))
            ->orderByDesc('students.sex')
            ->orderBy('students.last_name')
            ->orderBy('students.first_name')
            ->with(['enrollment.student', 'enrollment.program', 'enrollment.gradeLevel', 'subject', 'grades']);
    }

    private function classChosen(): bool
    {
        return filled($this->data['term_id'] ?? null) && filled($this->data['section_id'] ?? null) && filled($this->data['subject_id'] ?? null);
    }

    private function selectedPeriod(): ?string
    {
        $period = $this->data['period'] ?? null;

        return is_string($period) && isset($this->periodOptions($this->data['section_id'] ?? null)[$period]) ? $period : null;
    }

    private function resetFrom(string $field): void
    {
        $order = ['term_id', 'section_id', 'subject_id', 'period'];
        foreach (array_slice($order, array_search($field, $order, true) + 1) as $later) {
            $this->data[$later] = null;
        }
        $this->grades = [];
        $this->resetTable();
    }

    /** As on the faculty portal, choosing the subject opens its first grading period. */
    private function chooseSubject(): void
    {
        $this->data['period'] = filled($this->data['subject_id'] ?? null) ? array_key_first($this->periodOptions($this->data['section_id'] ?? null)) : null;
        $this->fillGrades();
        $this->resetTable();
    }

    /** A new level starts over: its current term, no section or subject yet. */
    private function chooseLevel(mixed $level): void
    {
        $termId = $this->defaultTermId(is_string($level) ? $level : null);
        $this->data['term_id'] = $termId;
        $this->data['school_year_id'] = $termId ? Term::find($termId)?->school_year_id : ($this->data['school_year_id'] ?? null);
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

    /** @return array<int, string> the school year's terms the level encodes in */
    private function termOptions(mixed $schoolYearId, mixed $level): array
    {
        return Term::query()->where('school_year_id', $schoolYearId ?: 0)->orderBy('starts_on')->orderBy('id')->get()
            ->filter(fn (Term $term) => $this->levelAccepts($level, $term))
            ->mapWithKeys(fn (Term $term) => [$term->id => $term->type->getLabel()])->all();
    }

    /**
     * Sections Handled: only the sections of the user's own classes this term (Class programs), as on the faculty
     * portal; the registrar checks other classes on Grade Sheets Verification.
     *
     * @return Collection<int, string>
     */
    private function sectionOptions(mixed $termId, mixed $level = null): Collection
    {
        $term = $termId ? Term::find($termId) : null;
        if (! $term || $this->departmentsOf($level) === []) {
            return collect();
        }

        $sheets = app(GradeSheetService::class);

        return Section::query()
            ->with(['gradeLevel', 'program'])
            ->where('school_year_id', $term->school_year_id)
            ->whereHas('gradeLevel', fn ($q) => $q->whereIn('department', $this->departmentsOf($level)))
            ->whereIn('id', $sheets->ownClasses(auth()->user(), $term->id)->select('section_id'))
            ->get()
            ->sortBy(fn (Section $s) => [$s->gradeLevel->sort_order, $s->name])
            ->mapWithKeys(fn (Section $s) => [$s->id => $s->label.($s->program ? ' · '.$s->program->code : '')]);
    }

    /**
     * Subjects Handled in the section: only the subjects assigned to the user (their own classes), labelled as on
     * the faculty portal (code · title · schedule · term).
     *
     * @return Collection<int, string>
     */
    private function subjectOptions(mixed $termId, mixed $sectionId): Collection
    {
        if (! $termId || ! $sectionId) {
            return collect();
        }

        $sheets = app(GradeSheetService::class);
        $classes = $sheets->ownClasses(auth()->user(), $termId)->where('section_id', $sectionId)->get()->groupBy('subject_id');
        $taken = EnrollmentSubject::query()
            ->join('enrollments', 'enrollments.id', '=', 'enrollment_subjects.enrollment_id')
            ->where('enrollments.term_id', $termId)
            ->whereRaw('COALESCE(enrollment_subjects.section_id, enrollments.section_id) = ?', [(int) $sectionId])
            ->get(['enrollment_subjects.subject_id', 'enrollment_subjects.term'])
            ->groupBy('subject_id');

        return Subject::query()
            ->whereIn('id', $classes->keys()->all())
            ->orderBy('code')
            ->get()
            ->mapWithKeys(function (Subject $subject) use ($classes, $taken) {
                $schedules = $classes[$subject->id] ?? collect();
                $times = $schedules->map(fn (ClassSchedule $class) => trim($class->component->getLabel().' '.$class->schedule_text))->implode('; ');
                $term = $schedules->first()?->subject_term ?? ($taken[$subject->id] ?? collect())->pluck('term')->filter()->first();

                return [$subject->id => collect([$subject->code, $subject->name, $times, $term?->getLabel()])->filter()->implode(' · ')];
            });
    }

    /** @return array<string, string> */
    private function periodOptions(mixed $sectionId): array
    {
        $section = $sectionId ? Section::with('gradeLevel')->find($sectionId) : null;

        return $section ? app(GradingService::class)->periods($section->gradeLevel->department, $section->school_year_id) : [];
    }

    /** A grade sheet of the chosen class (its periods are submitted together), once a grade is encoded. */
    private function classSheet(): ?GradeSheet
    {
        return $this->classChosen()
            ? GradeSheet::query()->where(['term_id' => $this->data['term_id'], 'section_id' => $this->data['section_id'], 'subject_id' => $this->data['subject_id']])->orderBy('id')->first()
            : null;
    }

    private function classStatus(): ?GradeSheetStatus
    {
        $sheet = $this->classSheet();

        return $sheet ? app(GradeSheetService::class)->classStatus($sheet) : null;
    }

    /** The signed-in user is the class's assigned instructor (Class programs). */
    private function teachesClass(): bool
    {
        return app(GradeSheetService::class)->teaches(auth()->user(), $this->data['term_id'] ?? null, $this->data['section_id'] ?? null, $this->data['subject_id'] ?? null);
    }

    /** The assigned instructor, until the class is verified. */
    private function canEncode(): bool
    {
        return $this->teachesClass() && ! ($this->classStatus()?->isLocked() ?? false);
    }

    private function sheetNote(): string
    {
        if (! $this->classChosen()) {
            return '';
        }
        if (! $this->teachesClass()) {
            return 'View only: the instructor assigned to this class on Class programs encodes and submits its grades.';
        }

        return match ($this->classStatus()) {
            GradeSheetStatus::Submitted => 'Submitted for verification: you can still correct grades and press Save until the registrar verifies them.',
            GradeSheetStatus::Verified => 'Verified by the registrar: changes go through Grades > Grade Modification.',
            GradeSheetStatus::Returned => "Returned by the registrar: {$this->classSheet()?->return_reason}",
            default => 'Type the grades and press Save. Once every period of every student is encoded, Save sends the class to the registrar for verification.',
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

    private function gradeStep(): float
    {
        return $this->usesPoints() ? 0.25 : ($this->section()?->gradeLevel->department->usesPointScale() ? 0.01 : 1);
    }

    private function scaleHint(): string
    {
        $section = $this->section();

        return $section ? app(GradingService::class)->scaleHint($section->gradeLevel->department, $section->school_year_id) : '';
    }
}
