<?php

namespace App\Modules\Students\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Enums\Regularity;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentRecordChange;
use App\Modules\Students\Services\CriticalInfoService;
use App\Modules\Students\Services\StudentNumberService;
use App\Support\Filament\InSidebarSection;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Admission > Change critical info.: correct a student's school record (not personal data).
 * Pick a student, then one of the operations. Every change asks for a reason and is listed below.
 */
class ChangeCriticalInfo extends Page implements HasTable
{
    use InSidebarSection;
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Admission';

    /** In the Admission menu's Student's Info Mgmt dropdown. */
    protected static ?string $navigationParentItem = "Student's Info Mgmt";

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = "Change Student's Critical Information";

    protected static ?string $title = 'Student critical information';

    protected static ?string $slug = 'change-critical-info';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('students.critical');
    }

    public function getSubheading(): ?string
    {
        return 'Change a student\'s school record: student ID, entry status and information, year level, course and curriculum, regularity. Personal details are edited on the student\'s profile.';
    }

    public function mount(): void
    {
        $id = request()->integer('student') ?: null;
        $this->form->fill(['student_id' => $id && Student::query()->whereKey($id)->exists() ? $id : null]);
    }

    public function student(): ?Student
    {
        $id = $this->data['student_id'] ?? null;

        return $id ? Student::query()->with(['program', 'curriculum', 'gradeLevel', 'entryTerm'])->find($id) : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('student_id')
                ->label('Student')
                ->placeholder('Search by student ID or name')
                ->searchable()
                ->live()
                ->getSearchResultsUsing(fn (string $search) => Student::query()
                    ->where(fn ($query) => $query->where('student_no', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%"))
                    ->orderBy('last_name')->limit(20)->get()
                    ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
                ->afterStateUpdated(fn () => $this->resetTable()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Student')->schema([EmbeddedSchema::make('form')]),

            Section::make('Current school record')
                ->visible(fn () => $this->student() !== null)
                ->headerActions([
                    Action::make('profile')->label('Open profile')->link()->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->url(fn () => StudentResource::getUrl('view', ['record' => $this->student()])),
                ])
                ->schema(fn () => $this->recordEntries()),

            Section::make('Operation')
                ->description('Help: choose what to change. Each change asks for the reason and is kept in the change history below.')
                ->visible(fn () => $this->student() !== null)
                ->schema([
                    Actions::make([
                        $this->changeStudentNoAction(),
                        $this->changeEntryStatusAction(),
                        $this->changeEntryInfoAction(),
                        $this->changeYearLevelAction(),
                        $this->changeCourseAction(),
                        $this->changeRegularityAction(),
                    ])->extraAttributes(['class' => 'pwc-operations']),
                ]),

            Text::make('Choose a student to see and change their school record.')
                ->visible(fn () => $this->student() === null),

            EmbeddedTable::make()->visible(fn () => $this->student() !== null),
        ]);
    }

    /** @return array<int, mixed> */
    private function recordEntries(): array
    {
        $s = $this->student();
        if (! $s) {
            return [];
        }

        $entry = fn (string $name, string $label, mixed $state) => TextEntry::make($name)->label($label)->state($state)->placeholder('-');

        return [
            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                $entry('r_student_no', 'Student ID', $s->student_no)->weight('bold')->copyable(),
                $entry('r_name', 'Name', $s->full_name),
                $entry('r_course', 'Course / strand', $s->program ? "{$s->program->code} - {$s->program->name}" : null),
                $entry('r_curriculum', 'Curriculum', $s->curriculum?->label),
                $entry('r_level', 'Year level', $s->gradeLevel?->name),
                $entry('r_regularity', 'Regularity', $s->regularity)->badge(),
                $entry('r_entry', 'Entry status', $s->entry_status)->badge(),
                $entry('r_admitted', 'Admitted', collect([$s->admitted_on?->format('M j, Y'), $s->entryTerm?->name])->filter()->implode(' · ') ?: null),
                $entry('r_last_school', 'Last school attended', collect([$s->last_school, $s->last_school_year, $s->public_school ? 'public school' : 'private school'])->filter()->implode(' · ') ?: null),
                $entry('r_prev_course', 'Previous course', $s->previous_course),
                $entry('r_status', 'Status', $s->status)->badge(),
                $entry('r_remarks', 'Entry remarks', $s->entry_remarks),
            ]),
        ];
    }

    private function reasonField(): Textarea
    {
        return Textarea::make('reason')
            ->label('Reason for the change')
            ->placeholder('e.g. wrong ID issued at registration; per approved shifting form no. 123')
            ->required()
            ->minLength(5)
            ->maxLength(255)
            ->rows(2);
    }

    /** Run a change; show validation messages as a notification and keep the modal open. */
    private function run(Action $action, callable $change, string $done): void
    {
        try {
            $change(app(CriticalInfoService::class), $this->student());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Not changed')->body(collect($e->errors())->flatten()->first())->send();
            $action->halt();
        }

        Notification::make()->success()->title($done)->send();
        $this->resetTable();
    }

    private function operation(string $name, string $label, Heroicon $icon): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->link()
            ->color('primary')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Save change')
            ->disabled(fn () => $this->student() === null);
    }

    public function changeStudentNoAction(): Action
    {
        return $this->operation('changeStudentNo', 'Change Student ID', Heroicon::OutlinedIdentification)
            ->modalDescription(fn () => 'Current ID: '.$this->student()?->student_no)
            ->schema([
                TextInput::make('student_no')
                    ->label('New student ID')
                    ->required()
                    ->maxLength(20)
                    ->placeholder('26-3464-372')
                    ->suffixAction(Action::make('generate')->icon(Heroicon::OutlinedArrowPath)->tooltip('Generate a new number')
                        ->action(fn (Set $set) => $set('student_no', app(StudentNumberService::class)->next()))),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (CriticalInfoService $s, Student $st) => $s->changeStudentNo($st, $data['student_no'], $data['reason']),
                'Student ID changed'));
    }

    public function changeEntryStatusAction(): Action
    {
        return $this->operation('changeEntryStatus', 'Change Student Entry Status Information', Heroicon::OutlinedArrowRightEndOnRectangle)
            ->fillForm(fn () => ['entry_status' => $this->student()?->entry_status?->value])
            ->schema([
                ToggleButtons::make('entry_status')->label('Entry status')->options(EntryStatus::class)->required()->columns(2),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (CriticalInfoService $s, Student $st) => $s->changeEntryStatus($st, $data['entry_status'] instanceof EntryStatus ? $data['entry_status'] : EntryStatus::from($data['entry_status']), $data['reason']),
                'Entry status changed'));
    }

    public function changeEntryInfoAction(): Action
    {
        return $this->operation('changeEntryInfo', 'Change Student Entry Information (Other)', Heroicon::OutlinedDocumentText)
            ->modalWidth('2xl')
            ->fillForm(fn () => ($s = $this->student()) ? [
                'admitted_on' => $s->admitted_on?->toDateString(), 'entry_term_id' => $s->entry_term_id,
                'last_school' => $s->last_school, 'last_school_year' => $s->last_school_year, 'public_school' => $s->public_school,
                'previous_course' => $s->previous_course, 'entry_remarks' => $s->entry_remarks,
            ] : [])
            ->schema([
                Grid::make(2)->schema([
                    DatePicker::make('admitted_on')->label('Date admitted'),
                    ...YearSemesterPicker::make('entry_term_id', YearSemesterPicker::terms(), 'Admitted in (semester)'),
                    TextInput::make('last_school')->label('Last school attended')->maxLength(255)->columnSpanFull(),
                    TextInput::make('last_school_year')->label('S.Y. last attended')->placeholder('2024-2025')->maxLength(20),
                    ToggleButtons::make('public_school')->label('Last school (Senior High fees)')
                        ->boolean(trueLabel: 'Public', falseLabel: 'Private')->icons([])->inline(),
                    TextInput::make('previous_course')->label('Previous course / strand')->maxLength(255),
                    TextInput::make('entry_remarks')->label('Remarks')->maxLength(255)->columnSpanFull()
                        ->placeholder('e.g. credentials: Form 138, TOR, honorable dismissal'),
                ]),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (CriticalInfoService $s, Student $st) => $s->changeEntryInfo($st, $data, $data['reason']),
                'Entry information changed'));
    }

    public function changeYearLevelAction(): Action
    {
        return $this->operation('changeYearLevel', "Change Student's Year level Information", Heroicon::OutlinedChartBar)
            ->fillForm(fn () => ['grade_level_id' => $this->student()?->grade_level_id])
            ->schema([
                Select::make('grade_level_id')
                    ->label('Year level')
                    ->required()
                    ->options(fn () => GradeLevel::query()
                        ->when($this->student()?->program, fn ($query, Program $p) => $query->where('department', $p->department))
                        ->orderBy('sort_order')->pluck('name', 'id'))
                    ->helperText('The year level the student is now in. It also changes automatically when the student is enrolled.'),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (CriticalInfoService $s, Student $st) => $s->changeYearLevel($st, GradeLevel::query()->findOrFail($data['grade_level_id']), $data['reason']),
                'Year level changed'));
    }

    public function changeCourseAction(): Action
    {
        return $this->operation('changeCourse', "Manage Student's Course, SY/SEM Information", Heroicon::OutlinedBookOpen)
            ->modalWidth('2xl')
            ->fillForm(fn () => ['program_id' => $this->student()?->program_id, 'curriculum_id' => $this->student()?->curriculum_id])
            ->schema([
                Grid::make(2)->schema([
                    Select::make('program_id')
                        ->label('Course / strand')
                        ->placeholder('None (Nursery to Grade 10)')
                        ->options(fn () => CurriculumResource::programOptions())
                        ->live()
                        ->afterStateUpdated(fn (Set $set) => $set('curriculum_id', null)),
                    Select::make('curriculum_id')
                        ->label('Curriculum')
                        ->options(fn (Get $get) => $get('program_id')
                            ? Curriculum::query()->where('program_id', $get('program_id'))->orderByDesc('effective_school_year')->get()
                                ->mapWithKeys(fn (Curriculum $c) => [$c->id => $c->label])
                            : [])
                        ->required(fn (Get $get) => filled($get('program_id')))
                        ->disabled(fn (Get $get) => blank($get('program_id'))),
                    ...YearSemesterPicker::tap(YearSemesterPicker::make('enrollment_id',
                        YearSemesterPicker::enrollments(fn () => Enrollment::query()->with('term.schoolYear')
                            ->where('student_id', $this->student()?->id ?? 0)
                            ->where(fn ($q) => $q->whereDoesntHave('subjects.grades')->orWhere('term_id', Term::current()?->id ?? 0))->get()),
                        'Also correct this semester\'s enrollment'),
                        fn (Select $semester) => $semester
                            ->placeholder('No, only from now on')
                            ->helperText('The current semester, and other semesters without encoded grades. Its subjects and grades stay as they are; re-assess it on the Assessment page so the fees follow the new course.')),
                ]),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (CriticalInfoService $s, Student $st) => $s->changeCourse(
                    $st,
                    filled($data['curriculum_id'] ?? null) ? Curriculum::query()->findOrFail($data['curriculum_id']) : null,
                    $data['reason'],
                    filled($data['enrollment_id'] ?? null) ? Enrollment::query()->findOrFail($data['enrollment_id']) : null,
                ),
                'Course and curriculum changed'));
    }

    public function changeRegularityAction(): Action
    {
        return $this->operation('changeRegularity', "Manage Student's Regularity Status", Heroicon::OutlinedAdjustmentsHorizontal)
            ->fillForm(fn () => ['regularity' => $this->student()?->regularity?->value])
            ->schema([
                ToggleButtons::make('regularity')->label('Regularity')->options(Regularity::class)->inline()->required()
                    ->helperText('Irregular students choose their subjects at enrollment (the enroll form starts on Irregular).'),
                $this->reasonField(),
            ])
            ->action(fn (array $data, Action $action) => $this->run($action,
                fn (CriticalInfoService $s, Student $st) => $s->changeRegularity($st, $data['regularity'] instanceof Regularity ? $data['regularity'] : Regularity::from($data['regularity']), $data['reason']),
                'Regularity changed'));
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Change history')
            ->query(fn () => StudentRecordChange::query()->with('changer')->where('student_id', $this->data['student_id'] ?? 0)->latest('id'))
            ->paginated([10, 25])
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('M j, Y g:i A'),
                TextColumn::make('operation')->label('Change')->formatStateUsing(fn (string $state) => StudentRecordChange::OPERATIONS[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('old_values')->label('From')->state(fn (StudentRecordChange $r) => self::describe($r->old_values ?? []))->listWithLineBreaks(),
                TextColumn::make('new_values')->label('To')->state(fn (StudentRecordChange $r) => self::describe($r->new_values ?? []))->listWithLineBreaks(),
                TextColumn::make('reason')->wrap(),
                TextColumn::make('changer.name')->label('By')->placeholder('-'),
            ])
            ->emptyStateHeading('No changes yet');
    }

    /** @return array<int, string> "Course: BSIT" style lines */
    public static function describe(array $values): array
    {
        $labels = [
            'student_no' => 'Student ID', 'entry_status' => 'Entry status', 'regularity' => 'Regularity',
            'grade_level_id' => 'Year level', 'program_id' => 'Course', 'curriculum_id' => 'Curriculum',
            'admitted_on' => 'Admitted', 'entry_term_id' => 'Admitted in', 'last_school' => 'Last school',
            'last_school_year' => 'S.Y. last attended', 'public_school' => 'Public school (1 = public, 0 = private)', 'previous_course' => 'Previous course', 'entry_remarks' => 'Remarks',
            'enrollment' => 'Enrollment corrected',
        ];

        return collect($values)->map(function ($v, string $k) use ($labels) {
            $text = match ($k) {
                'entry_status' => EntryStatus::tryFrom((string) $v)?->getLabel(),
                'regularity' => Regularity::tryFrom((string) $v)?->getLabel(),
                'grade_level_id' => $v ? GradeLevel::query()->whereKey($v)->value('name') : null,
                'program_id' => $v ? Program::query()->whereKey($v)->value('code') : null,
                'curriculum_id' => $v ? Curriculum::query()->withTrashed()->find($v)?->label : null,
                'entry_term_id' => $v ? Term::query()->find($v)?->name : null,
                default => $v,
            };

            return ($labels[$k] ?? $k).': '.(filled($text) ? $text : '-');
        })->values()->all();
    }
}
