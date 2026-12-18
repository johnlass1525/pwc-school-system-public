<?php

namespace App\Modules\Faculty\Filament\Pages;

use App\Models\User;
use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Faculty\Models\FacultyAttendance;
use App\Modules\Faculty\Models\FacultyRecord;
use App\Modules\Faculty\Services\FacultyClassroom;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeSheet;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section as ClassSection;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ChecklistService;
use App\Modules\Registrar\Services\GradeSheetService;
use App\Modules\Registrar\Services\GradingService;
use App\Modules\Registrar\Services\TranscriptService;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class FacultyWorkspace extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'workspace';

    protected static ?string $title = 'Faculty Portal';

    #[Locked]
    public FacultyPage $screen = FacultyPage::Syllabus;

    /** @var array<string, mixed> */
    public array $data = [];

    /** @var array<int|string, mixed> Grade Sheets: the roster's grade inputs for the chosen period, by subject line id */
    public array $grades = [];

    public static function canAccess(): bool
    {
        return (bool) static::signedInUser()?->canAccessFacultyPortal();
    }

    /**
     * The teacher signed in on the panel this page is open in: the Faculty Portal, or Administration, where the same
     * pages sit under the Faculty module so the other modules stay in the sidebar (user request 2026-12-18).
     */
    private static function signedInUser(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User ? $user : null;
    }

    private static function isInAdministration(): bool
    {
        return Filament::getCurrentPanel()?->getId() === 'admin';
    }

    public static function getNavigationItems(): array
    {
        return array_map(
            fn (FacultyPage $page, int $index): NavigationItem => NavigationItem::make($page->label())
                ->group(static::isInAdministration() ? FacultyPage::MODULE : $page->group())->sort($index)->icon($page->icon())
                ->visible(fn (): bool => static::canAccess())
                ->url(fn (): string => static::getUrl($page === FacultyPage::Syllabus ? [] : ['screen' => $page->value]))
                ->isActiveWhen(fn (): bool => original_request()->routeIs(static::getRouteName())
                    && original_request()->query('screen', FacultyPage::Syllabus->value) === $page->value),
            FacultyPage::cases(), array_keys(FacultyPage::cases()),
        );
    }

    public function mount(): void
    {
        $screen = request()->query('screen', FacultyPage::Syllabus->value);
        $page = is_string($screen) ? FacultyPage::tryFrom($screen) : null;
        abort_unless($page !== null, 404);

        $this->screen = $page;
        $currentTerm = Term::current();
        $this->form->fill([
            'school_year_id' => $currentTerm?->school_year_id ?? SchoolYear::current()?->id,
            'term_id' => $currentTerm?->id,
            'attendance_date' => today()->toDateString(),
            'recorded_on' => today()->toDateString(),
        ]);
    }

    public function getTitle(): string
    {
        return $this->screen->label();
    }

    public static function getNavigationLabel(): string
    {
        $screen = original_request()->query('screen', FacultyPage::Syllabus->value);

        return (is_string($screen) ? FacultyPage::tryFrom($screen)?->label() : null) ?? 'Faculty Portal';
    }

    public function content(Schema $schema): Schema
    {
        if ($this->screen === FacultyPage::Grades) {
            return $schema->components([
                EmbeddedSchema::make('form'),
                View::make('faculty::grade-class-details')
                    ->visible(fn (): bool => $this->selectedClass !== null)
                    ->viewData(fn (): array => ['class' => $this->selectedClass, 'sheet' => $this->selectedGradeSheet]),
                Group::make([EmbeddedTable::make()])->extraAttributes(['class' => 'faculty-grade-roster'])
                    ->visible(fn (): bool => $this->selectedClass !== null && $this->selectedGradePeriod() !== null),
            ]);
        }

        if ($this->screen === FacultyPage::Referrals) {
            return $schema->components([
                EmbeddedSchema::make('form'),
                Group::make([EmbeddedTable::make()])->visible(fn (): bool => $this->selectedTermId !== null),
            ]);
        }

        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([
                    Action::make('save')->label($this->saveLabel())->submit('save')
                        ->visible(fn (): bool => $this->canSave()),
                ])]),
            ...match ($this->screen) {
                FacultyPage::FinalGrades => [$this->finalGradeSheet()],
                FacultyPage::Transcript, FacultyPage::Checklist => [
                    View::make('faculty::student-record')
                        ->visible(fn (): bool => $this->selectedSubject !== null)
                        ->viewData(fn (): array => $this->studentRecord()),
                ],
                FacultyPage::Attendance, FacultyPage::EncodeReferral => [],
                default => [
                    Group::make([EmbeddedTable::make()])->visible(fn (): bool => $this->selectedClass !== null
                        && (! $this->screen->selectsStudent() || $this->selectedSubject !== null)),
                ],
            },
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $isGradeSheet = $this->screen === FacultyPage::Grades;

        return $schema->statePath('data')->components([
            Section::make($isGradeSheet ? 'Class and grading period' : 'Class selection')
                ->columns($isGradeSheet ? ['md' => 3] : 2)
                ->extraAttributes(['class' => $isGradeSheet ? 'faculty-selection faculty-grade-filters' : 'faculty-selection'])
                ->schema([
                    Select::make('school_year_id')->label('School Year')->required()->live()
                        ->options(fn (): array => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                        ->afterStateUpdated(function (): void {
                            $this->data['term_id'] = null;
                            $this->selectTerm();
                        }),
                    Select::make('term_id')->label('Semester')->required()->live()
                        ->options(fn (): array => $this->termOptions())
                        ->disabled(fn (): bool => $this->schoolYearId() === null)
                        ->afterStateUpdated(fn () => $this->selectTerm()),
                    ...($isGradeSheet ? [
                        Select::make('section_id')->label('Section Handled')->required()->live()->searchable()
                            ->options(fn (): array => $this->gradeSectionOptions)
                            ->disabled(fn (): bool => $this->selectedTermId === null)
                            ->afterStateUpdated(fn () => $this->clearClassSelection()),
                    ] : []),
                    Select::make('class_id')->label($isGradeSheet ? 'Subject Handled' : 'Assigned Class')
                        ->required($this->screen !== FacultyPage::Referrals)->searchable()->live()
                        ->columnSpan($isGradeSheet ? ['md' => 2] : 1)
                        ->placeholder(match ($this->screen) {
                            FacultyPage::Grades => 'Select a subject',
                            FacultyPage::Referrals => 'All assigned classes',
                            default => 'Select a class',
                        })
                        ->disabled(fn (): bool => $this->selectedTermId === null || ($isGradeSheet && $this->gradeSectionId() === null))
                        ->options(fn (): array => $this->classOptions)
                        ->afterStateUpdated(fn () => $this->selectClass()),
                    ...($isGradeSheet ? [
                        Select::make('period')->label('Grades for')->required()->live()
                            ->options(fn (): array => $this->gradePeriods)
                            ->disabled(fn (): bool => $this->selectedClass === null)
                            ->afterStateUpdated(function (): void {
                                unset($this->selectedGradeSheet);
                                $this->fillGrades();
                                $this->resetTable();
                            }),
                    ] : []),
                    ...($this->screen->selectsStudent() ? [
                        Select::make('subject_id')->label('Student')->required()->searchable()->live()
                            ->disabled(fn (): bool => $this->selectedClass === null)
                            ->options(fn (): array => $this->studentOptions())
                            ->afterStateUpdated(fn () => $this->selectStudent()),
                    ] : []),
                    Text::make('You have no assigned classes for this school year and semester.')
                        ->columnSpanFull()->visible(fn (): bool => $this->selectedTermId !== null
                            && ($isGradeSheet ? $this->gradeSectionOptions === [] : $this->classOptions === [])),
                ]),
            ...match ($this->screen) {
                FacultyPage::Attendance => [$this->attendanceFields()],
                FacultyPage::Grades, FacultyPage::Transcript, FacultyPage::Checklist, FacultyPage::FinalGrades, FacultyPage::Referrals => [],
                default => [
                    Section::make($this->screen === FacultyPage::EncodeReferral ? 'New referral' : 'New record')
                        ->visible(fn (): bool => $this->selectedClass !== null)
                        ->schema($this->recordFields()),
                ],
            },
        ]);
    }

    protected function getHeaderActions(): array
    {
        $isFinalReport = $this->screen === FacultyPage::FinalGrades;

        return [
            Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)
                ->visible(fn (): bool => match ($this->screen) {
                    FacultyPage::FinalGrades => $this->selectedClass !== null,
                    FacultyPage::Transcript, FacultyPage::Checklist => $this->selectedSubject !== null,
                    default => false,
                })
                ->url(fn (): ?string => $isFinalReport && $this->selectedClass ? route('faculty.documents.grade-sheet', $this->selectedClass) : null)
                ->openUrlInNewTab($isFinalReport)
                ->alpineClickHandler($isFinalReport ? null : 'window.print()'),
        ];
    }

    private function schoolYearId(): ?int
    {
        return filter_var($this->data['school_year_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
    }

    /** @return array<int, string> */
    private function termOptions(): array
    {
        return Term::query()->where('school_year_id', $this->schoolYearId() ?? 0)
            ->orderBy('starts_on')->orderBy('id')->get()
            ->mapWithKeys(fn (Term $term): array => [$term->id => $term->type->getLabel()])->all();
    }

    #[Computed]
    public function selectedTermId(): ?int
    {
        $yearId = $this->schoolYearId();
        $termId = filter_var($this->data['term_id'] ?? null, FILTER_VALIDATE_INT);

        return $yearId && $termId ? Term::query()->where('school_year_id', $yearId)->whereKey($termId)->value('id') : null;
    }

    /** @return Builder<ClassSchedule> */
    private function termClasses(): Builder
    {
        return app(FacultyClassroom::class)->classes($this->teacher())->where('term_id', $this->selectedTermId ?? 0);
    }

    /** @return array<int, string> */
    #[Computed]
    public function gradeSectionOptions(): array
    {
        return ClassSection::withTrashed()->whereIn('id', $this->termClasses()->select('section_id'))
            ->with(['gradeLevel', 'program'])->orderBy('name')->get()
            ->mapWithKeys(fn (ClassSection $section): array => [$section->id => $section->label
                .($section->program ? ' · '.$section->program->code : '')])->all();
    }

    private function gradeSectionId(): ?int
    {
        return filter_var($this->data['section_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
    }

    /** @return Builder<ClassSchedule> */
    private function selectableClasses(): Builder
    {
        return $this->termClasses()->when($this->screen === FacultyPage::Grades, fn (Builder $classes): Builder => $classes
            ->where('section_id', $this->gradeSectionId() ?? 0));
    }

    /** @return array<int, string> */
    #[Computed]
    public function classOptions(): array
    {
        $classroom = app(FacultyClassroom::class);

        return $this->selectableClasses()->with(['subject', 'section', 'term.schoolYear'])
            ->orderBy('section_id')->orderBy('subject_id')->orderBy('id')->get()
            ->mapWithKeys(fn (ClassSchedule $class): array => [$class->id => $this->screen === FacultyPage::Grades
                ? "{$class->subject->code} · {$class->subject->name} · {$class->component->getLabel()} {$class->schedule_text}"
                    .($class->subject_term ? ' · '.$class->subject_term->getLabel() : '')
                : $classroom->classLabel($class)])
            ->all();
    }

    #[Computed]
    public function selectedClass(): ?ClassSchedule
    {
        $id = filter_var($this->data['class_id'] ?? null, FILTER_VALIDATE_INT);

        return $id ? $this->selectableClasses()->with(['term', 'section.gradeLevel', 'subject', 'instructor', 'room'])->find($id) : null;
    }

    #[Computed]
    public function selectedGradeSheet(): ?GradeSheet
    {
        $class = $this->selectedClass;
        $period = $this->selectedGradePeriod();

        return $class && $period !== null ? app(GradeSheetService::class)->sheetForClass($class, $period) : null;
    }

    /** @return Collection<int, EnrollmentSubject> */
    #[Computed]
    public function roster(): Collection
    {
        return $this->selectedClass
            ? app(FacultyClassroom::class)->roster($this->selectedClass, enrolledOnly: $this->screen === FacultyPage::Attendance)
                ->with('grades')->get()
            : new Collection;
    }

    #[Computed]
    public function selectedSubject(): ?EnrollmentSubject
    {
        $id = filter_var($this->data['subject_id'] ?? null, FILTER_VALIDATE_INT);

        return $id ? $this->roster->find($id) : null;
    }

    /** @return array<int, string> */
    private function studentOptions(): array
    {
        return $this->roster
            ->mapWithKeys(fn (EnrollmentSubject $subject): array => [$subject->id => $this->studentLabel($subject)])
            ->all();
    }

    private function studentLabel(EnrollmentSubject $subject): string
    {
        $student = $subject->enrollment->student;

        return "{$student->full_name} ({$student->student_no})";
    }

    private function selectTerm(): void
    {
        unset($this->selectedTermId, $this->gradeSectionOptions);
        $this->data['section_id'] = null;
        $this->clearClassSelection();
    }

    private function clearClassSelection(): void
    {
        unset($this->classOptions);
        $this->data['class_id'] = null;
        $this->selectClass();
    }

    private function selectClass(): void
    {
        unset($this->selectedClass, $this->roster, $this->selectedSubject, $this->gradePeriods, $this->selectedGradeSheet);
        $this->data['subject_id'] = null;
        $this->data['title'] = null;
        $this->data['details'] = null;

        if ($this->screen === FacultyPage::Grades) {
            $this->data['period'] = array_key_first($this->gradePeriods);
            $this->fillGrades();
        }

        if ($this->screen === FacultyPage::Attendance) {
            $this->loadAttendance();
        }

        if ($this->screen->recordKind() !== null || $this->screen === FacultyPage::Grades) {
            $this->resetTable();
        }
    }

    private function selectStudent(): void
    {
        unset($this->selectedSubject);
    }

    /** @return array<string, string> */
    #[Computed]
    public function gradePeriods(): array
    {
        $class = $this->selectedClass;

        return $class ? app(GradingService::class)->periods($class->section->gradeLevel->department, $class->term->school_year_id) : [];
    }

    private function selectedGradePeriod(): ?string
    {
        $period = $this->data['period'] ?? null;

        return is_string($period) && isset($this->gradePeriods[$period]) ? $period : null;
    }

    private function attendanceFields(): Section
    {
        return Section::make('Class attendance')->visible(fn (): bool => $this->selectedClass !== null)
            ->schema(fn (): array => [
                DatePicker::make('attendance_date')->label('Attendance date')->required()->maxDate(today())->live()
                    ->afterStateUpdated(fn () => $this->loadAttendance()),
                $this->attendanceRoster(),
            ]);
    }

    private function attendanceRoster(): View
    {
        $table = View::make('faculty::attendance-roster');
        $students = [];

        foreach ($this->roster as $subject) {
            $name = $this->studentLabel($subject);
            $students[$subject->id] = $name;
            $table->childComponents([
                Select::make("attendance.{$subject->id}")
                    ->label("Attendance status for {$name}")->hiddenLabel()
                    ->options(FacultyAttendance::STATUSES)->placeholder('Choose status'),
            ], key: "student-{$subject->id}");
        }

        return $table->viewData(['students' => $students]);
    }

    private function loadAttendance(): void
    {
        $class = $this->selectedClass;
        $date = $this->data['attendance_date'] ?? null;
        $this->data['attendance'] = $class && $date
            ? FacultyAttendance::query()->where('class_schedule_id', $class->id)->where('attendance_date', $date)
                ->pluck('status', 'enrollment_subject_id')->all()
            : [];
    }

    private function finalGradeSheet(): Section
    {
        return Section::make('Class roster')->visible(fn (): bool => $this->selectedClass !== null)
            ->description(fn (): ?string => $this->selectedClass ? app(FacultyClassroom::class)->classLabel($this->selectedClass) : null)
            ->schema([
                RepeatableEntry::make('gradeSheet')->hiddenLabel()->placeholder('No students in this class.')
                    ->state(fn (): array => $this->gradeRows())
                    ->table([
                        TableColumn::make('Student ID'), TableColumn::make('Student'),
                        TableColumn::make('Final grade'), TableColumn::make('Remarks'),
                    ])->schema([
                        TextEntry::make('number'), TextEntry::make('name'),
                        TextEntry::make('final')->placeholder('—'), TextEntry::make('remark')->placeholder('—'),
                    ]),
            ]);
    }

    /** @return list<array<string, ?string>> */
    private function gradeRows(): array
    {
        return $this->roster->map(fn (EnrollmentSubject $subject): array => [
            'number' => $subject->enrollment->student->student_no,
            'name' => $subject->enrollment->student->full_name,
            'final' => $subject->final_grade,
            'remark' => $subject->remark?->getLabel(),
        ])->all();
    }

    /** @return array<string, mixed> */
    private function studentRecord(): array
    {
        $student = $this->selectedSubject?->enrollment->student;
        if ($student === null) {
            return ['student' => null];
        }

        $service = $this->screen === FacultyPage::Transcript ? TranscriptService::class : ChecklistService::class;

        return [...app($service)->build($student), 'screen' => $this->screen];
    }

    /** @return list<Component> */
    private function recordFields(): array
    {
        $kind = $this->screen->recordKind();

        return [
            TextInput::make('title')->label(match ($kind) {
                FacultyPage::Fieldwork => 'Organization or placement',
                FacultyPage::EncodeReferral => 'Referral reason',
                default => 'Title',
            })->required()->trim()->maxLength(160),
            DatePicker::make('recorded_on')->label(match ($kind) {
                FacultyPage::Fieldwork => 'Start date',
                FacultyPage::Assignments => 'Due date',
                FacultyPage::EncodeReferral => 'Referral date',
                default => 'Date',
            })->default(today())->required(),
            ...($kind === FacultyPage::Fieldwork ? [
                DatePicker::make('ends_on')->label('End date')->afterOrEqual('recorded_on'),
            ] : []),
            Textarea::make('details')->label(match ($kind) {
                FacultyPage::Syllabus => 'Course outline',
                FacultyPage::LessonPlan => 'Objectives and activities',
                FacultyPage::Assignments => 'Instructions',
                FacultyPage::Fieldwork => 'Placement details',
                default => 'Details',
            })->required()->trim()->maxLength(12000)->rows(5),
        ];
    }

    public function table(Table $table): Table
    {
        if ($this->screen === FacultyPage::Grades) {
            return $this->gradeRosterTable($table);
        }

        return $table->query(fn (): Builder => $this->tableQuery())
            ->defaultSort('recorded_on', 'desc')
            ->emptyStateHeading('No records yet')
            ->columns([
                TextColumn::make('title')->label('Title')->searchable()->wrap(),
                TextColumn::make('recorded_on')->label('Date')->date()->sortable(),
                TextColumn::make('ends_on')->label('End date')->date()->visible(fn (): bool => $this->screen === FacultyPage::Fieldwork),
                TextColumn::make('student.full_name')->label('Student')
                    ->visible(fn (): bool => $this->screen === FacultyPage::Referrals),
                TextColumn::make('classSchedule.subject.code')->label('Subject')
                    ->visible(fn (): bool => $this->screen === FacultyPage::Referrals),
                TextColumn::make('classSchedule.section.name')->label('Section')
                    ->visible(fn (): bool => $this->screen === FacultyPage::Referrals),
                TextColumn::make('details')->wrap()->limit(160),
            ])
            ->recordActions([
                Action::make('view')->label('View')->schema(fn (): array => $this->recordFields())
                    ->fillForm(fn (FacultyRecord $record): array => $record->attributesToArray())
                    ->disabledForm()->modalSubmitAction(false)->modalCancelActionLabel('Close'),
                Action::make('edit')->label('Edit')->schema(fn (): array => $this->recordFields())
                    ->fillForm(fn (FacultyRecord $record): array => $record->attributesToArray())
                    ->action(function (FacultyRecord $record, array $data): void {
                        app(FacultyClassroom::class)->updateRecord($this->teacher(), $this->screen->recordKind(), $record, $data);
                        Notification::make()->success()->title('Record updated')->send();
                    }),
                Action::make('archive')->color('danger')->requiresConfirmation()
                    ->action(function (FacultyRecord $record): void {
                        app(FacultyClassroom::class)->archiveRecord($this->teacher(), $this->screen->recordKind(), $record);
                        Notification::make()->success()->title('Record archived')->send();
                    }),
            ]);
    }

    private function gradeRosterTable(Table $table): Table
    {
        return $table->query(function (): Builder {
            $class = $this->selectedClass;

            return $class && $this->selectedGradePeriod() !== null
                ? app(FacultyClassroom::class)->roster($class)->with(['grades', 'enrollment.program', 'enrollment.gradeLevel', 'subject'])
                : EnrollmentSubject::query()->whereKey(0);
        })
            ->heading('Student grade roster')
            ->description(fn (): ?string => $this->canEncodeGrades()
                ? 'Type the grades and press Save. Once every period of every student is encoded, Save sends the class to the Registrar for verification.'
                : null)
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
                ViewColumn::make('period_grade')->label(fn (): string => $this->gradePeriods[$this->selectedGradePeriod()] ?? 'Period Grade')
                    ->view('registrar::grades.grade-input')
                    ->viewData(fn (): array => ['editable' => $this->canEncodeGrades(), 'period' => $this->selectedGradePeriod() ?? '', 'step' => $this->gradeStep()])
                    ->alignEnd(),
                TextColumn::make('final_grade')->label('Final Grade')->alignEnd()->placeholder('—'),
                TextColumn::make('remark')->label('Remarks')->badge()->placeholder('—'),
            ])
            ->headerActions([$this->saveGradesAction()]);
    }

    /**
     * Save the grades typed in the roster. A changed recorded grade asks for the reason (audit log). When the save
     * completes every period of every student, it also submits the class for verification, so that is confirmed first.
     */
    private function saveGradesAction(): Action
    {
        return Action::make('saveGrades')
            ->label('Save')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->visible(fn (): bool => $this->canEncodeGrades())
            ->modalHidden(fn (): bool => ! $this->changesRecordedGrades() && ! $this->completesClass())
            ->modalHeading('Save grades')
            ->modalDescription(fn (): ?string => $this->completesClass()
                ? 'Every student will have grades for every period, so saving also submits the class to the Registrar for verification. You can still correct grades until the Registrar verifies them.'
                : null)
            ->modalSubmitActionLabel('Save')
            ->schema(fn (): array => $this->changesRecordedGrades() ? [
                TextInput::make('change_reason')->label('Reason for changing recorded grades')->required()->trim()->maxLength(255),
            ] : [])
            ->action(fn (array $data) => $this->saveGrades($data['change_reason'] ?? null));
    }

    /** The grades typed for the chosen period: saved together, then the class is submitted once it is complete. */
    public function saveGrades(?string $reason = null): void
    {
        $class = $this->selectedClass;
        $period = $this->selectedGradePeriod();
        abort_unless($class && $period !== null, 403);
        $this->resetErrorBag();

        try {
            app(FacultyClassroom::class)->saveGrades($this->teacher(), $class->id, $period, $this->grades, $reason);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator?->errors() ?? $e->errors());
            Notification::make()->danger()->title('Grades not saved')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }

        unset($this->roster, $this->selectedGradeSheet);
        $this->fillGrades();
        $this->flushCachedTableRecords();
        $sheets = app(GradeSheetService::class);
        $sheet = $this->classGradeSheet();
        $missing = $sheet ? $sheets->missingPeriodGrades($sheet) : [];
        if ($sheet === null || $missing !== []) {
            Notification::make()->success()->title('Grades saved')
                ->body($missing ? 'Still to encode: '.collect($missing)->map(fn (int $count, string $label) => "{$label} ({$count})")->implode(', ').'. The class goes to the Registrar once every period is complete.' : null)
                ->send();

            return;
        }
        if ($sheets->classStatus($sheet) === GradeSheetStatus::Submitted) {
            Notification::make()->success()->title('Grades saved')->body('The class is with the Registrar for verification.')->send();

            return;
        }

        try {
            $sheets->submit($sheet, $this->teacher());
        } catch (ValidationException $e) {
            Notification::make()->warning()->title('Grades saved, not submitted')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }
        unset($this->selectedGradeSheet);
        Notification::make()->success()->title('Grades saved and submitted for verification')->send();
    }

    /** Load the roster's inputs with the saved grades of the chosen period. */
    private function fillGrades(): void
    {
        $period = $this->selectedGradePeriod();
        $this->grades = $period === null ? [] : $this->roster
            ->mapWithKeys(fn (EnrollmentSubject $line): array => [$line->id => ($g = $line->gradeFor($period)?->grade) !== null ? GradingService::number((float) $g) : ''])
            ->all();
        $this->resetErrorBag();
    }

    /** The class is not verified yet and a period is chosen. */
    private function canEncodeGrades(): bool
    {
        $sheet = $this->classGradeSheet();

        return $this->selectedClass !== null && $this->selectedGradePeriod() !== null
            && ! ($sheet && app(GradeSheetService::class)->classStatus($sheet)->isLocked());
    }

    /** A grade sheet of the chosen class (its periods are submitted together), once a grade is encoded. */
    private function classGradeSheet(): ?GradeSheet
    {
        $class = $this->selectedClass;

        return $class ? GradeSheet::query()->where(['term_id' => $class->term_id, 'section_id' => $class->section_id, 'subject_id' => $class->subject_id])
            ->orderBy('id')->first() : null;
    }

    /** A recorded grade of the period was changed in the roster (it needs a reason). */
    private function changesRecordedGrades(): bool
    {
        $period = $this->selectedGradePeriod() ?? '';

        return $this->roster->contains(function (EnrollmentSubject $line) use ($period): bool {
            $old = $line->gradeFor($period)?->grade;
            $value = trim((string) ($this->grades[$line->id] ?? ''));

            return $old !== null && $value !== '' && (float) $old !== (float) $value;
        });
    }

    /** Saving the typed grades leaves no period of any student without a grade. */
    private function completesClass(): bool
    {
        $class = $this->selectedClass;
        if ($class === null || ($period = $this->selectedGradePeriod()) === null) {
            return false;
        }
        $sheet = new GradeSheet(['term_id' => $class->term_id, 'section_id' => $class->section_id, 'subject_id' => $class->subject_id, 'period' => $period]);
        $sheets = app(GradeSheetService::class);

        $current = $this->classGradeSheet();

        return ! ($current && $sheets->classStatus($current) === GradeSheetStatus::Submitted)
            && $sheets->lines($sheet)->isNotEmpty() && $sheets->missingPeriodGrades($sheet, $this->grades, $period) === [];
    }

    /** College point grades step by 0.25 when typed directly; percentages by whole numbers. */
    private function gradeStep(): float
    {
        $class = $this->selectedClass;
        if ($class === null) {
            return 0.01;
        }
        $department = $class->section->gradeLevel->department;

        return app(GradingService::class)->entersPoints($department, $class->term->school_year_id) ? 0.25 : ($department->usesPointScale() ? 0.01 : 1);
    }

    /** @return Builder<FacultyRecord> */
    private function tableQuery(): Builder
    {
        $kind = $this->screen->recordKind();
        if ($kind === null) {
            return FacultyRecord::query()->whereRaw('1 = 0');
        }

        $query = app(FacultyClassroom::class)->records($this->teacher(), $kind);
        if ($this->screen === FacultyPage::Referrals) {
            return $query->whereRelation('classSchedule', 'term_id', $this->selectedTermId ?? 0)
                ->when(filled($this->data['class_id'] ?? null), fn (Builder $records): Builder => $records
                    ->where('class_schedule_id', $this->selectedClass?->id ?? 0))
                ->with(['student', 'classSchedule.subject', 'classSchedule.section']);
        }

        return $query->where('class_schedule_id', $this->selectedClass?->id ?? 0)
            ->where('enrollment_subject_id', $this->selectedSubject?->id);
    }

    public function save(): void
    {
        abort_unless($this->canSave(), 403);
        $data = $this->form->getState();
        $classroom = app(FacultyClassroom::class);
        $teacher = $this->teacher();
        $classId = (int) $data['class_id'];

        try {
            match ($this->screen) {
                FacultyPage::Attendance => $classroom->saveAttendance($teacher, $classId, $data['attendance_date'], $data['attendance'] ?? []),
                default => $classroom->createRecord($teacher, $classId, $this->screen->recordKind(),
                    isset($data['subject_id']) ? (int) $data['subject_id'] : null,
                    array_intersect_key($data, array_flip(['title', 'recorded_on', 'ends_on', 'details']))),
            };
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $key): array => ['data.'.$key => $messages])->all());
        }

        unset($this->roster, $this->selectedSubject);
        $this->data['title'] = null;
        $this->data['details'] = null;
        $this->flushCachedTableRecords();
        Notification::make()->success()->title(match ($this->screen) {
            FacultyPage::Attendance => 'Attendance saved',
            FacultyPage::EncodeReferral => 'Referral saved',
            default => 'Record saved',
        })->send();
    }

    private function canSave(): bool
    {
        if ($this->selectedClass === null || ($this->screen->selectsStudent() && $this->selectedSubject === null)) {
            return false;
        }

        return match ($this->screen) {
            FacultyPage::Attendance => $this->roster->isNotEmpty(),
            FacultyPage::Grades, FacultyPage::Referrals => false,
            default => $this->screen->recordKind() !== null,
        };
    }

    private function saveLabel(): string
    {
        return match ($this->screen) {
            FacultyPage::Attendance => 'Save attendance',
            FacultyPage::EncodeReferral => 'Save referral',
            default => 'Save record',
        };
    }

    private function teacher(): User
    {
        $user = static::signedInUser();
        abort_unless($user instanceof User && $user->canAccessFacultyPortal(), 403);

        return $user;
    }
}
