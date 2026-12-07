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
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Grades > Grade Sheets: the faculty portal's Grade Sheets page (Class and grading period, the class panel and the
 * student grade roster with Enter grade / Edit grade on each row), after first choosing the level the grades are
 * for (College, Senior High or Pre-Nursery to Grade 10). Only the instructor assigned to the class (Class programs)
 * encodes and submits it for the registrar's verification (Grade Sheets Verification); a teacher sees only their own
 * classes, the registrar sees every class read-only. A submitted or verified sheet can't be changed here.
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
                                ->afterStateUpdated(fn () => $this->resetTable()),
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
                TextColumn::make('period_grade')->label(fn (): string => $this->periodOptions($this->data['section_id'] ?? null)[$this->selectedPeriod()] ?? 'Period Grade')
                    ->state(fn (EnrollmentSubject $record): ?string => $record->gradeFor($this->selectedPeriod() ?? '')?->grade)
                    ->alignEnd()->placeholder('—'),
                TextColumn::make('final_grade')->label('Final Grade')->alignEnd()->placeholder('—'),
                TextColumn::make('remark')->label('Remarks')->badge()->placeholder('—'),
            ])
            ->recordActions([$this->encodeGradeAction()]);
    }

    /** The faculty portal's Enter grade / Edit grade, for the class's instructor while the sheet is open. */
    private function encodeGradeAction(): Action
    {
        return Action::make('encodeGrade')
            ->label(fn (EnrollmentSubject $record): string => $record->gradeFor($this->selectedPeriod() ?? '') ? 'Edit grade' : 'Enter grade')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (EnrollmentSubject $record): bool => $this->canEncode() && $record->enrollment->status === EnrollmentStatus::Enrolled)
            ->modalHeading(fn (EnrollmentSubject $record): string => "{$record->enrollment->student->full_name} ({$record->enrollment->student->student_no})")
            ->modalDescription(fn (): string => $this->scaleHint())
            ->modalSubmitActionLabel('Save grade')
            ->fillForm(fn (EnrollmentSubject $record): array => ['grade' => $record->gradeFor($this->selectedPeriod() ?? '')?->grade])
            ->schema(fn (EnrollmentSubject $record): array => [
                TextInput::make('grade')->label($this->periodOptions($this->data['section_id'] ?? null)[$this->selectedPeriod()] ?? 'Grade')
                    ->numeric()->step($this->gradeStep())->required(),
                TextInput::make('change_reason')->label('Reason for changing a recorded grade')->trim()->maxLength(255)
                    ->helperText('Saved to the audit log.')
                    ->visible($record->gradeFor($this->selectedPeriod() ?? '') !== null),
            ])
            ->action(function (EnrollmentSubject $record, array $data, Schema $schema): void {
                $period = $this->selectedPeriod();
                abort_unless($period !== null && $this->teachesClass(), 403);

                try {
                    app(GradingService::class)->encode($record, $period, (string) $data['grade'], auth()->user(), $data['change_reason'] ?? null);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(collect($exception->errors())
                        ->mapWithKeys(fn (array $messages, string $key): array => [$schema->getStatePath().'.'.($key === 'change_reason' ? 'change_reason' : 'grade') => $messages])
                        ->all());
                }

                $this->flushCachedTableRecords();
                Notification::make()->success()->title('Grade saved')->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('submitSheet')
                ->label('Submit for verification')
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription('The registrar checks and verifies the grades before students see them. Once submitted, the grades can only be changed if the registrar returns the sheet.')
                ->visible(fn () => $this->sheet() !== null && $this->canEncode())
                ->action(function () {
                    try {
                        app(GradeSheetService::class)->assertTeaches(auth()->user(), $this->sheet());
                        app(GradeSheetService::class)->submit($this->sheet(), auth()->user());
                    } catch (ValidationException $e) {
                        Notification::make()->danger()->title('Not submitted')->body(collect($e->errors())->flatten()->first())->send();

                        return;
                    }
                    $this->flushCachedTableRecords();
                    Notification::make()->success()->title('Grade sheet submitted for verification')->send();
                }),
        ];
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
        $this->resetTable();
    }

    /** As on the faculty portal, choosing the subject opens its first grading period. */
    private function chooseSubject(): void
    {
        $this->data['period'] = filled($this->data['subject_id'] ?? null) ? array_key_first($this->periodOptions($this->data['section_id'] ?? null)) : null;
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

    /** The grade sheet of the chosen class and period, once a grade is encoded. */
    private function sheet(): ?GradeSheet
    {
        $period = $this->selectedPeriod();

        return $this->classChosen() && $period
            ? GradeSheet::query()->where(['term_id' => $this->data['term_id'], 'section_id' => $this->data['section_id'], 'subject_id' => $this->data['subject_id'], 'period' => $period])->first()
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
        if (! $this->classChosen()) {
            return '';
        }
        if (! $this->teachesClass()) {
            return 'View only: the instructor assigned to this class on Class programs encodes and submits its grades.';
        }
        $sheet = $this->sheet();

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
