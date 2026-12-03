<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\ClassComponent;
use App\Modules\Registrar\Enums\ClassSchedule as ClassScheduleEnum;
use App\Modules\Registrar\Enums\OfferingType;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Resources\Curricula\CurriculumResource;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Room;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\ClassScheduleService;
use App\Modules\Registrar\Services\ProspectusService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Class programs / sections: pick course, curriculum year, year level and semester, a section
 * (or a new one), a subject and its Lec/Lab part, then the days, time, room and instructor.
 * The schedules already made are listed below.
 */
class ClassPrograms extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?int $navigationSort = 25;

    protected static ?string $title = 'Class programs';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return \App\Modules\Accounts\Support\PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    private static function canEdit(): bool
    {
        return (bool) auth()->user()?->can('registrar.setup');
    }

    public function mount(): void
    {
        $this->form->fill([
            'term_id' => Term::current()?->id,
            'component' => ClassComponent::Lec->value,
            'offering_type' => OfferingType::Regular->value,
        ]);
    }

    // ---- helpers over the current selection -------------------------------------------------

    private function program(Get $get): ?Program
    {
        return $get('program_id') ? Program::find($get('program_id')) : null;
    }

    private function level(Get $get): ?GradeLevel
    {
        return $get('grade_level_id') ? GradeLevel::find($get('grade_level_id')) : null;
    }

    private function term(Get $get): ?Term
    {
        return $get('term_id') ? Term::find($get('term_id')) : null;
    }

    /** @return array{scheduled: array<int, string>, missing: array<int, string>}|null */
    private function coverage(Get $get): ?array
    {
        $section = $get('section_id') ? Section::find($get('section_id')) : null;
        $term = $this->term($get);
        $level = $this->level($get);
        if (! $section || ! $term || ! $level) {
            return null;
        }

        return app(ClassScheduleService::class)->coverage($section, $term, $level,
            $get('curriculum_id') ? Curriculum::find($get('curriculum_id')) : null);
    }

    /** "Block section: 6 of 8 curriculum subjects scheduled. Missing: ..." */
    private function coverageText(Get $get): string
    {
        $coverage = $this->coverage($get);
        $section = $get('section_id') ? Section::find($get('section_id')) : null;
        if ($coverage === null || ! $section) {
            return '';
        }
        $total = count($coverage['scheduled']) + count($coverage['missing']);
        $text = sprintf('%s section: %d of %d curriculum subjects scheduled.', $section->typeLabel(), count($coverage['scheduled']), $total);

        return $coverage['missing'] !== [] ? $text.' Missing: '.implode(', ', $coverage['missing']).'.' : $text;
    }

    private function coverageComplete(Get $get): bool
    {
        return ($this->coverage($get)['missing'] ?? ['x']) === [];
    }

    private function usesSubjectTerms(Get $get): bool
    {
        $program = $this->program($get);
        $term = $this->term($get);

        return $program && $term && SubjectTerm::appliesTo($program->department, $term->type);
    }

    private function subject(Get $get): ?Subject
    {
        return $get('subject_id') ? Subject::find($get('subject_id')) : null;
    }

    /** @return array<int, string> */
    private function subjectOptions(Get $get): array
    {
        $program = $this->program($get);
        if (! $program) {
            return [];
        }

        if ($get('is_requested')) {
            return Subject::query()->where('department', $program->department)->where('is_active', true)->orderBy('code')->get()
                ->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} - {$s->name}"])->all();
        }

        $term = $this->term($get);
        if (! $get('curriculum_id') || ! $get('grade_level_id') || ! $term) {
            return [];
        }

        $subjectTerm = $get('subject_term') instanceof SubjectTerm ? $get('subject_term')->value : $get('subject_term');

        return CurriculumSubject::query()
            ->with('subject')
            ->where('curriculum_id', $get('curriculum_id'))
            ->where('grade_level_id', $get('grade_level_id'))
            ->when($term->type !== TermType::FullYear, fn ($q) => $q->where('term_type', $term->type))
            ->when(filled($subjectTerm), fn ($q) => $q->where(fn ($q) => $q->where('term', $subjectTerm)->orWhereNull('term')))
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn (CurriculumSubject $r) => [$r->subject_id => "{$r->subject->code} - {$r->subject->name}"])
            ->all();
    }

    public function form(Schema $schema): Schema
    {
        $reset = fn (array $fields) => fn (Set $set) => collect($fields)->each(fn ($f) => $set($f, null));

        return $schema
            ->statePath('data')
            ->components([
                SchemaSection::make('Offerings for course')
                    ->columns(4)
                    ->schema([
                        Select::make('program_id')
                            ->label('Course')
                            ->options(fn () => CurriculumResource::programOptions())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set) use ($reset) {
                                $reset(['curriculum_id', 'grade_level_id', 'section_id', 'subject_id'])($set);
                                // Senior High classes run on the full-year term; College on a semester.
                                $department = $this->program($get)?->department;
                                $term = $this->term($get);
                                if ($department && (! $term || ! $department->acceptsTerm($term->type)) && ($default = Term::defaultFor($department))) {
                                    $set('term_id', $default->id);
                                    $set(\App\Support\Forms\YearSemesterPicker::yearField('term_id'), $default->schoolYear->name);
                                }
                            })
                            ->columnSpan(2),
                        Select::make('curriculum_id')
                            ->label('Curriculum year')
                            ->options(fn (Get $get) => $get('program_id')
                                ? Curriculum::query()->where('program_id', $get('program_id'))->orderByDesc('effective_school_year')->get()
                                    ->mapWithKeys(fn (Curriculum $c) => [$c->id => trim(($c->effective_school_year ?? $c->name)
                                        .($c->major ? " (major in {$c->major})" : '')
                                        .($c->class_schedule === ClassScheduleEnum::Evening ? ' · Evening' : ''))])
                                : [])
                            ->live()
                            ->afterStateUpdated($reset(['subject_id'])),
                        Select::make('grade_level_id')
                            ->label('Year')
                            ->options(fn (Get $get) => $this->program($get)
                                ? GradeLevel::query()->where('department', $this->program($get)->department)->orderBy('sort_order')->get()
                                    ->mapWithKeys(fn (GradeLevel $l) => [$l->id => ProspectusService::yearLabel($l)])
                                : [])
                            ->required()
                            ->live()
                            ->afterStateUpdated($reset(['section_id', 'subject_id'])),
                        ...\App\Support\Forms\YearSemesterPicker::tap(\App\Support\Forms\YearSemesterPicker::make('term_id',
                            \App\Support\Forms\YearSemesterPicker::terms(filter: fn (Term $t, Get $get) => ($department = $this->program($get)?->department)
                                ? $department->acceptsTerm($t->type)
                                : $t->type !== TermType::FullYear)),
                            fn (Select $term) => $term
                                ->required()
                                ->live()
                                ->afterStateUpdated($reset(['section_id', 'subject_id']))),
                        ToggleButtons::make('subject_term')
                            ->label('Term')
                            ->options(SubjectTerm::class)
                            ->inline()
                            ->visible(fn (Get $get) => $this->usesSubjectTerms($get))
                            ->live()
                            ->afterStateUpdated($reset(['subject_id']))
                            ->helperText('Unselected = whole semester.'),
                    ]),

                SchemaSection::make('Section')
                    ->columns(2)
                    ->schema([
                        Select::make('section_id')
                            ->label('Section')
                            ->placeholder('Select / enter new')
                            // Sections of every school year, so one can be used again; an older one is set up for this
                            // school year when its first schedule is added.
                            ->options(fn (Get $get) => ($term = $this->term($get)) && $get('grade_level_id')
                                ? app(ClassScheduleService::class)->reusableSections($term, (int) $get('grade_level_id'), $get('program_id') ? (int) $get('program_id') : null)
                                    ->mapWithKeys(fn (Section $s) => [$s->id => "{$s->name} ({$s->typeLabel()})"
                                        .($s->school_year_id !== $term->school_year_id ? " · from {$s->schoolYear?->name}" : '')])
                                : [])
                            ->helperText('Sections of every school year are listed. One from another year is reused for this school year when you add a schedule.')
                            ->live(),
                        TextInput::make('new_section')
                            ->label('New section name')
                            ->placeholder('e.g. BSIT 1-A')
                            ->maxLength(50)
                            ->visible(fn (Get $get) => blank($get('section_id')))
                            ->helperText('Created for this school year when you add the first schedule.'),
                        Toggle::make('new_section_is_block')
                            ->label('Block section')
                            ->default(true)
                            ->inline(false)
                            ->visible(fn (Get $get) => blank($get('section_id')))
                            ->helperText('Block: the full curriculum load for block-load students. Off: non-block, subjects for irregular students.'),
                        Text::make(fn (Get $get) => $this->coverageText($get))
                            ->color(fn (Get $get) => $this->coverageComplete($get) ? 'success' : 'warning')
                            ->visible(fn (Get $get) => $this->coverageText($get) !== '')
                            ->columnSpanFull(),
                    ]),

                SchemaSection::make('Subject')
                    ->columns(4)
                    ->schema([
                        Toggle::make('is_requested')
                            ->label('Is requested subject?')
                            ->helperText('Any subject, not only this year/semester of the curriculum.')
                            ->live()
                            ->afterStateUpdated($reset(['subject_id']))
                            ->columnSpan(4),
                        Select::make('subject_id')
                            ->label('Subject')
                            ->options(fn (Get $get) => $this->subjectOptions($get))
                            // Curriculum subjects: a plain dropdown that follows the Year/Semester choice.
                            // Requested subjects (any subject) can be searched by code or title.
                            ->searchable(fn (Get $get) => (bool) $get('is_requested'))
                            ->native(fn (Get $get) => ! $get('is_requested'))
                            ->key(fn (Get $get) => 'subject-'.md5(json_encode([$get('curriculum_id'), $get('grade_level_id'), $get('term_id'), $get('subject_term'), $get('is_requested')])))
                            ->required()
                            ->live()
                            ->columnSpan(2),
                        Select::make('offering_type')
                            ->label('Subject offering type')
                            ->options(OfferingType::class)
                            ->required(),
                        Text::make(fn (Get $get) => ($s = $this->subject($get))
                            ? "Subject title: {$s->name}   (Lec unit: ".number_format((float) $s->lec_units, 1).', Lab unit: '.number_format((float) $s->lab_units, 1).')'
                            : '')
                            ->weight('bold')
                            ->columnSpan(4),
                    ]),

                SchemaSection::make('Schedule')
                    ->columns(4)
                    ->schema([
                        CheckboxList::make('days')
                            ->label('Schedule (M-T-W-TH-F-SAT-S)')
                            ->options(array_combine(array_keys(ClassSchedule::DAYS), array_keys(ClassSchedule::DAYS)))
                            ->columns(7)
                            ->gridDirection('row')
                            ->required()
                            ->columnSpan(4),
                        TimePicker::make('time_from')->label('Time from')->seconds(false)->required(),
                        TimePicker::make('time_to')->label('Time to')->seconds(false)->required()->after('time_from'),
                        Select::make('room_id')
                            ->label('Room no.')
                            ->placeholder('Optional to set')
                            ->options(fn () => Room::query()->assignable()->orderBy('building')->orderBy('code')->get()->mapWithKeys(fn (Room $r) => [$r->id => $r->label]))
                            ->searchable(),
                        Select::make('instructor_id')
                            ->label('Instructor')
                            ->placeholder('Optional to set')
                            ->options(fn () => Employee::query()->active()->orderBy('last_name')->get()->mapWithKeys(fn (Employee $e) => [$e->id => $e->full_name]))
                            ->searchable(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('add')
                ->footer([
                    Actions::make([
                        Action::make('add')->label('Add schedule')->icon(Heroicon::OutlinedPlus)->submit('add')->visible(fn () => self::canEdit()),
                    ]),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function add(ClassScheduleService $service): void
    {
        abort_unless(self::canEdit(), 403);
        $data = $this->form->getState();

        $term = Term::query()->findOrFail($data['term_id']);
        $sectionId = $data['section_id'] ?? null;
        if ($sectionId) {
            // A section from another school year: the same section in this school year (created on first use).
            $sectionId = $service->sectionInYear(Section::query()->findOrFail($sectionId), $term)[0]->id;
        } else {
            if (blank($data['new_section'] ?? null)) {
                throw ValidationException::withMessages(['data.new_section' => 'Choose a section or type a new section name.']);
            }
            $sectionId = $service->sectionFor($term, GradeLevel::query()->findOrFail($data['grade_level_id']),
                Program::query()->find($data['program_id']), $data['new_section'], (bool) ($data['new_section_is_block'] ?? true))->id;
        }

        try {
            $service->save([
                ...$data,
                'section_id' => $sectionId,
                'curriculum_id' => ($data['is_requested'] ?? false) ? null : ($data['curriculum_id'] ?? null),
            ]);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(
                collect($e->errors())->mapWithKeys(fn ($m, $field) => ["data.{$field}" => $m])->all()
            );
        }

        Notification::make()->success()->title('Schedule added')->send();

        // Keep the course/year/semester/section; clear the subject and time for the next entry.
        $this->data = [
            ...$this->data,
            'section_id' => $sectionId,
            'new_section' => null,
            'subject_id' => null,
            'component' => ClassComponent::Lec->value,
            'days' => [],
            'time_from' => null,
            'time_to' => null,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(fn () => ($s = Section::find($this->data['section_id'] ?? null)) ? "Class program of {$s->name}" : 'Class programs this semester')
            ->description('Choose a section above to view one section.')
            ->query(fn () => ClassSchedule::query()
                ->with(['subject', 'section', 'room', 'instructor'])
                ->where('term_id', $this->data['term_id'] ?? 0)
                ->when($this->data['section_id'] ?? null, fn (Builder $q, $id) => $q->where('section_id', $id))
                ->when(! ($this->data['section_id'] ?? null) && ($this->data['grade_level_id'] ?? null),
                    fn (Builder $q) => $q->whereHas('section', fn ($s) => $s->where('grade_level_id', $this->data['grade_level_id'])))
                ->orderBy('section_id')->orderBy('time_from'))
            ->paginated(false)
            ->columns([
                TextColumn::make('section.name')->label('Section')->sortable(),
                TextColumn::make('subject.code')->label('Subject')->weight('bold')->description(fn (ClassSchedule $r) => $r->subject->name),
                TextColumn::make('units')->label('Lec/Lab units')
                    ->state(fn (ClassSchedule $r) => sprintf('%.1f/%.1f', $r->subject->lec_units, $r->subject->lab_units)),
                TextColumn::make('subject_term')->label('Term')->badge()->color('warning')->placeholder('-'),
                TextColumn::make('days')->label('Days')->state(fn (ClassSchedule $r) => ClassSchedule::formatDays($r->days ?? [])),
                TextColumn::make('time_from')->label('Time')
                    ->state(fn (ClassSchedule $r) => ClassSchedule::formatTime($r->time_from).' - '.ClassSchedule::formatTime($r->time_to)),
                TextColumn::make('room.code')->label('Room')->placeholder('-'),
                TextColumn::make('instructor.last_name')->label('Instructor')
                    ->formatStateUsing(fn (ClassSchedule $r) => $r->instructor?->full_name)->placeholder('-'),
                TextColumn::make('offering_type')->label('Type')->badge()->color('gray')
                    ->description(fn (ClassSchedule $r) => $r->is_requested ? 'Requested' : null),
            ])
            ->recordActions([
                Action::make('editSchedule')
                    ->label('Edit')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => self::canEdit())
                    ->fillForm(fn (ClassSchedule $record) => [
                        'days' => $record->days,
                        'time_from' => $record->time_from,
                        'time_to' => $record->time_to,
                        'room_id' => $record->room_id,
                        'instructor_id' => $record->instructor_id,
                        'offering_type' => $record->offering_type->value,
                    ])
                    ->schema([
                        CheckboxList::make('days')->label('Days')->options(array_combine(array_keys(ClassSchedule::DAYS), array_keys(ClassSchedule::DAYS)))
                            ->columns(7)->gridDirection('row')->required(),
                        Grid::make(2)->schema([
                            TimePicker::make('time_from')->seconds(false)->required(),
                            TimePicker::make('time_to')->seconds(false)->required()->after('time_from'),
                            Select::make('room_id')->label('Room')->placeholder('None')
                                ->options(fn () => Room::query()->assignable()->orderBy('building')->orderBy('code')->get()->mapWithKeys(fn (Room $r) => [$r->id => $r->label])),
                            Select::make('instructor_id')->label('Instructor')->placeholder('None')->searchable()
                                ->options(fn () => Employee::query()->active()->orderBy('last_name')->get()->mapWithKeys(fn (Employee $e) => [$e->id => $e->full_name])),
                            Select::make('offering_type')->options(OfferingType::class)->required(),
                        ]),
                    ])
                    ->action(function (ClassSchedule $record, array $data, Action $action) {
                        try {
                            app(ClassScheduleService::class)->save([...$record->only($record->getFillable()), ...$data], $record);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->implode(' '))->persistent()->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title('Schedule updated')->send();
                    }),
                DeleteAction::make()->visible(fn () => self::canEdit()),
            ])
            ->emptyStateHeading('No schedules yet')
            ->emptyStateDescription('Pick the course, year, semester and section above, then add each subject\'s days and time.');
    }
}
