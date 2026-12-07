<?php

namespace App\Modules\Registrar\Filament\Resources\Enrollments;

use App\Modules\Accounting\Filament\Pages\Assessment as AssessmentPage;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Support\Filament\InSidebarSection;
use Filament\Navigation\NavigationItem;
use App\Support\Forms\YearSemesterPicker;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\CreateEnrollment;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\ListEnrollments;
use App\Modules\Registrar\Filament\Resources\Enrollments\Pages\ViewEnrollment;
use App\Modules\Registrar\Filament\Resources\Enrollments\RelationManagers\SubjectsRelationManager;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentService;
use App\Modules\Registrar\Services\ProspectusService;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use App\Modules\Students\Models\Student;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use UnitEnum;

class EnrollmentResource extends Resource
{
    use ChecksPageAccess;
    use InSidebarSection {
        getNavigationItems as sectionNavigationItems;
    }

    protected static ?string $model = Enrollment::class;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    /** In the Advising & Scheduling dropdown of the Enrollment menu. */
    protected static ?string $navigationParentItem = 'Advising & Scheduling';

    protected static ?int $navigationSort = 1;

    /** The enrollments list, named as on the old system's menu. */
    protected static ?string $navigationLabel = 'Advise a student';

    /** Advise a student, and the Assessment page (optional fees, print form) right after advising. */
    public static function getNavigationItems(): array
    {
        return [
            ...static::sectionNavigationItems(),
            NavigationItem::make('Assessment (Optional fees / Print Form)')
                ->group(static::getNavigationGroup())
                ->parentItem(static::getNavigationParentItem())
                ->sort(3)
                ->url(fn (): string => AssessmentPage::getUrl())
                ->visible(fn (): bool => AssessmentPage::canAccess())
                ->activeWhen(fn (): bool => false), // the Assessment page is in Fees & Assessment
        ];
    }

    /** @return Collection<int, string> term id => "2026-2027 1st Semester", newest first */
    public static function termOptions(): Collection
    {
        return Term::query()
            ->join('school_years', 'school_years.id', '=', 'terms.school_year_id')
            ->orderByDesc('school_years.starts_on')
            ->orderBy('terms.id')
            ->select('terms.*')
            ->get()
            ->mapWithKeys(fn (Term $t) => [$t->id => $t->name]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                SchemaSection::make('Student')
                    ->columnSpanFull()
                    ->schema([
                        Select::make('student_id')
                            ->label('Student')
                            ->required()
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search) => Student::query()
                                ->where('status', StudentStatus::Active)
                                ->where(fn (Builder $q) => $q
                                    ->where('student_no', 'like', "%{$search}%")
                                    ->orWhere('last_name', 'like', "%{$search}%")
                                    ->orWhere('first_name', 'like', "%{$search}%"))
                                ->orderBy('last_name')
                                ->limit(20)
                                ->get()
                                ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"]))
                            ->getOptionLabelUsing(fn ($value) => ($s = Student::find($value)) ? "{$s->student_no} - {$s->full_name}" : null)
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set) {
                                // Start from the student's school record: year level standing and regularity.
                                $student = self::student($get);
                                if ($student?->grade_level_id && ! $get('grade_level_id')) {
                                    $set('grade_level_id', $student->grade_level_id);
                                }
                                if ($student?->regularity) {
                                    $set('load_type', $student->regularity === \App\Modules\Students\Enums\Regularity::Irregular ? LoadType::Irregular->value : LoadType::Block->value);
                                }
                                self::fillProgramFromStudent($get, $set);
                                self::fitTerm($get, $set);
                            })
                            ->helperText('Search by student no. or name. Register new students under Admission → Registration first.'),
                        // Enrollment flow: downpayment (cashier) or promissory note comes first.
                        \Filament\Schemas\Components\Text::make(function (Get $get) {
                            $student = self::student($get);
                            $term = $get('term_id') ? Term::query()->find($get('term_id')) : null;

                            return $student && $term ? $term->name.': '.app(\App\Modules\Accounting\Services\EnrollmentClearanceService::class)->summary($student, $term) : '';
                        })
                            ->color(function (Get $get) {
                                $student = self::student($get);
                                $term = $get('term_id') ? Term::query()->find($get('term_id')) : null;

                                return $student && $term && app(\App\Modules\Accounting\Services\EnrollmentClearanceService::class)->problem($student, $term) ? 'danger' : 'success';
                            })
                            ->visible(fn (Get $get, string $operation) => $operation === 'create' && $get('student_id') && $get('term_id') && config('fees.require_downpayment')),
                    ]),

                SchemaSection::make('Placement')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms(), 'Semester / term'), fn (Select $term) => $term
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('section_id', null))
                            ->helperText('Pre-Nursery to Grade 10 and Senior High: Full year. College: a semester.')),
                        Select::make('grade_level_id')
                            ->label('Grade level')
                            ->options(GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id'))
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set) {
                                $set('section_id', null);
                                self::fillProgramFromStudent($get, $set);
                                self::fitTerm($get, $set);
                            }),
                        Select::make('program_id')
                            ->label(fn (Get $get) => self::level($get)?->department === Department::SeniorHigh ? 'Strand' : 'Program')
                            ->options(fn (Get $get) => Program::query()
                                ->where('department', self::level($get)?->department)
                                ->where('is_active', true)
                                ->get()
                                ->mapWithKeys(fn (Program $p) => [$p->id => "{$p->code} - {$p->name}"]))
                            ->visible(fn (Get $get) => (bool) self::level($get)?->department->requiresProgram())
                            ->required(fn (Get $get) => (bool) self::level($get)?->department->requiresProgram())
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set) {
                                $set('section_id', null);
                                $set('curriculum_id', self::defaultCurriculumId($get));
                            }),
                        Select::make('curriculum_id')
                            ->label('Curriculum')
                            ->options(fn (Get $get) => $get('program_id')
                                ? Curriculum::query()->where('program_id', $get('program_id'))
                                    ->where(fn (Builder $q) => $q->where('is_active', true)->orWhere('id', self::student($get)?->curriculum_id))
                                    ->orderByDesc('effective_school_year')->get()
                                    ->mapWithKeys(fn (Curriculum $c) => [$c->id => $c->label])
                                : [])
                            ->visible(fn (Get $get) => (bool) self::level($get)?->department->requiresProgram())
                            ->required(fn (Get $get) => (bool) self::level($get)?->department->requiresProgram())
                            ->helperText(fn (Get $get) => ($s = self::student($get))?->curriculum_id && (int) $get('curriculum_id') !== (int) $s->curriculum_id
                                ? "Changes the student's curriculum (currently {$s->curriculum?->name})."
                                : "Subjects are loaded from this curriculum for the year level and semester.")
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::refreshChosenSubjects($get, $set)),
                        Select::make('section_id')
                            ->label('Section')
                            ->placeholder(fn (Get $get) => self::sectionRequired($get) ? 'Choose' : 'Assign later')
                            ->required(fn (Get $get) => self::sectionRequired($get))
                            ->helperText(fn (Get $get) => self::sectionRequired($get) ? 'Required for a block-section load: its class program gives the schedule and rooms.' : null)
                            ->options(fn (Get $get) => self::sectionOptions($get)),
                    ]),

                // Senior High / College: whole block load, or pick the subjects (irregular students).
                SchemaSection::make('Subjects')
                    ->columnSpanFull()
                    ->visible(fn (Get $get) => (bool) self::level($get)?->department->requiresProgram())
                    ->schema([
                        ToggleButtons::make('load_type')
                            ->label('Load')
                            ->options(LoadType::class)
                            ->default(LoadType::Block->value)
                            ->inline()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set) {
                                $set('section_id', null); // block and non-block sections differ
                                self::refreshChosenSubjects($get, $set);
                            })
                            ->helperText(fn (Get $get) => self::isIrregular($get)
                                ? 'Tick the subjects the student will take. Back subjects from other year levels are listed too; subjects whose prerequisites are not yet passed cannot be ticked.'
                                : 'All subjects of the year level and semester in the curriculum are enrolled.'),
                        CheckboxList::make('subject_ids')
                            ->label('Subjects to enroll')
                            ->options(fn (Get $get) => self::offer($get)->mapWithKeys(fn ($o) => [
                                $o['line']->subject_id => "{$o['line']->subject->code} - {$o['line']->subject->name} · ".number_format((float) $o['line']->subject->units, 1).' units',
                            ])->all())
                            ->descriptions(fn (Get $get) => self::offer($get)->mapWithKeys(fn ($o) => [
                                $o['line']->subject_id => trim(ProspectusService::yearLabel($o['line']->gradeLevel)
                                    .($o['line']->term ? " · {$o['line']->term->getLabel()}" : '')
                                    .($o['unmet'] ? " · needs {$o['unmet']}" : '')),
                            ])->all())
                            ->disableOptionWhen(fn (string $value, Get $get) => (self::offer($get)->firstWhere(fn ($o) => (string) $o['line']->subject_id === $value)['unmet'] ?? '') !== '')
                            ->bulkToggleable()
                            ->columns(2)
                            ->visible(fn (Get $get) => self::isIrregular($get))
                            ->required(fn (Get $get) => self::isIrregular($get))
                            ->live()
                            ->helperText(function (Get $get) {
                                $units = self::offer($get)->whereIn('line.subject_id', array_map('intval', (array) $get('subject_ids')))->sum(fn ($o) => (float) $o['line']->subject->units);
                                $max = self::maxLoad($get);
                                $text = 'Total: '.number_format($units, 1).' units'.($max !== null ? ' of the maximum '.number_format($max, 1).' units' : '');

                                return $max !== null && $units > $max
                                    ? new \Illuminate\Support\HtmlString('<span style="color:#b91c1c;font-weight:600">'.e($text).' — over the maximum load. Remove subjects to enroll.</span>')
                                    : $text;
                            }),
                    ]),
            ]);
    }

    /** Senior High / College block-section load needs its section (see EnrollmentService::enroll). */
    private static function sectionRequired(Get $get): bool
    {
        return config('curriculum.block_requires_section')
            && (bool) self::level($get)?->department->requiresProgram()
            && ! self::isIrregular($get);
    }

    private static function isIrregular(Get $get): bool
    {
        $state = $get('load_type');

        return ($state instanceof LoadType ? $state : LoadType::tryFrom((string) $state)) === LoadType::Irregular;
    }

    /** Subjects the student may choose this semester (see EnrollmentService::offerableSubjects). */
    private static function offer(Get $get): Collection
    {
        $student = self::student($get);
        $term = $get('term_id') ? Term::find($get('term_id')) : null;
        $curriculum = $get('curriculum_id') ? Curriculum::find($get('curriculum_id')) : null;

        if (! $student || ! $term || ! $curriculum) {
            return collect();
        }

        // Computed once per request for the same choices (the form asks several times).
        $key = implode('|', [$student->id, $term->id, $curriculum->id, $get('grade_level_id')]);

        return self::$offerCache[$key] ??= app(EnrollmentService::class)
            ->offerableSubjects($student, $curriculum, $term, self::level($get));
    }

    /** @var array<string, Collection> */
    private static array $offerCache = [];

    /** Maximum units for the chosen year level and semester (the curriculum's block load). */
    private static function maxLoad(Get $get): ?float
    {
        $term = $get('term_id') ? Term::find($get('term_id')) : null;
        $curriculum = $get('curriculum_id') ? Curriculum::find($get('curriculum_id')) : null;
        $level = self::level($get);

        return $term && $level ? app(EnrollmentService::class)->maxLoad($level, $term, $curriculum) : null;
    }

    /** Irregular: pre-tick the student's own year-level subjects that can be taken. */
    private static function refreshChosenSubjects(Get $get, Set $set): void
    {
        $set('subject_ids', self::isIrregular($get)
            ? self::offer($get)->filter(fn ($o) => $o['own_level'] && $o['unmet'] === '')->map(fn ($o) => (string) $o['line']->subject_id)->values()->all()
            : []);
    }

    private static function student(Get $get): ?Student
    {
        return $get('student_id') ? Student::with('curriculum')->find($get('student_id')) : null;
    }

    /** The student's own curriculum if it's for the chosen program, else the program's newest one. */
    private static function defaultCurriculumId(Get $get): ?int
    {
        if (! $get('program_id')) {
            return null;
        }

        $student = self::student($get);
        if ($student?->curriculum_id && (int) $student->program_id === (int) $get('program_id')) {
            return $student->curriculum_id;
        }

        return Curriculum::latestFor((int) $get('program_id'))?->id;
    }

    /** Pre-fill program and curriculum from the student's record when they fit the chosen grade level. */
    public static function fillProgramFromStudent(Get $get, Set $set): void
    {
        $student = self::student($get);
        $level = self::level($get);

        if ($student?->program_id && $level && $student->program?->department === $level->department) {
            $set('program_id', $student->program_id);
        } elseif ($level && ! $level->department->requiresProgram()) {
            $set('program_id', null);
        }

        $set('curriculum_id', self::defaultCurriculumId($get));
    }

    /**
     * A grade level that enrolls differently from the chosen term (e.g. Grade 7 on a semester) moves the term to
     * its default: the current school year's Full year, or the current semester for College.
     */
    private static function fitTerm(Get $get, Set $set): void
    {
        $department = self::level($get)?->department;
        $term = $get('term_id') ? Term::find($get('term_id')) : null;
        if (! $department || ($term && $department->acceptsTerm($term->type))) {
            return;
        }
        if ($default = Term::defaultFor($department)) {
            $set('term_id', $default->id);
            $set(YearSemesterPicker::yearField('term_id'), $default->schoolYear->name);
            $set('section_id', null);
        }
    }

    private static function level(Get $get): ?GradeLevel
    {
        return $get('grade_level_id') ? GradeLevel::find($get('grade_level_id')) : null;
    }

    /** @return Collection<int, string> */
    public static function sectionOptions(Get $get): Collection
    {
        $term = $get('term_id') ? Term::find($get('term_id')) : null;
        if (! $term || ! $get('grade_level_id')) {
            return collect();
        }

        // Senior High / College: block sections for a block load, non-block sections for irregular students.
        $byType = (bool) self::level($get)?->department->requiresProgram();

        return Section::query()
            ->where('school_year_id', $term->school_year_id)
            ->where('grade_level_id', $get('grade_level_id'))
            ->where(fn (Builder $q) => $q->whereNull('program_id')->orWhere('program_id', $get('program_id')))
            ->when($byType, fn (Builder $q) => $q->where('is_block', ! self::isIrregular($get)))
            // College: Regular or Evening sections, as the chosen curriculum.
            ->forClassOf($get('curriculum_id') ? Curriculum::find($get('curriculum_id')) : null)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Section $s) => [$s->id => "{$s->name}{$s->classSuffix()} ({$s->enrolledCount($term)}/{$s->capacity})"]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextEntry::make('student.student_no')
                    ->label('Student no.')
                    ->weight('bold')
                    ->url(fn (Enrollment $record) => StudentResource::getUrl('view', ['record' => $record->student_id])),
                TextEntry::make('student.full_name')->label('Name')->columnSpan(2),
                TextEntry::make('status')->badge(),
                TextEntry::make('term.name')->label('Term'),
                TextEntry::make('gradeLevel.name')->label('Grade level'),
                TextEntry::make('program.code')->label('Program / strand')->placeholder('-'),
                TextEntry::make('section.name')->label('Section')->placeholder('Not assigned'),
                TextEntry::make('load_type')->label('Load')->badge()
                    ->visible(fn (Enrollment $record) => $record->curriculum_id !== null),
                TextEntry::make('curriculum.label')->label('Curriculum')->placeholder('-')->columnSpan(2)
                    ->visible(fn (Enrollment $record) => $record->curriculum_id !== null),
                TextEntry::make('enrolled_at')->label('Enrolled')->dateTime('M j, Y g:i A'),
                TextEntry::make('remarks')->placeholder('-'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['student', 'term', 'gradeLevel', 'program', 'section']))
            ->defaultSort('enrolled_at', 'desc')
            ->columns([
                TextColumn::make('student.student_no')->label('Student no.')->searchable(),
                TextColumn::make('student.last_name')
                    ->label('Name')
                    ->formatStateUsing(fn (Enrollment $record) => $record->student->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('term.name')->label('Term'),
                TextColumn::make('gradeLevel.name')->label('Grade level'),
                TextColumn::make('program.code')->label('Program')->placeholder('-'),
                TextColumn::make('section.name')->label('Section')->placeholder('-'),
                TextColumn::make('load_type')->label('Load')->badge()
                    ->formatStateUsing(fn (LoadType $state, Enrollment $record) => $record->curriculum_id ? $state->getLabel() : '-')
                    ->toggleable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('enrolled_at')->label('Enrolled')->date()->sortable(),
            ])
            ->filters([
                SelectFilter::make('school_year')
                    ->label('School year')
                    ->options(SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id'))
                    ->default(fn () => SchoolYear::current()?->id)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $year) => $q->whereHas('term', fn (Builder $t) => $t->where('school_year_id', $year)))),
                YearSemesterPicker::semesterFilter(),
                SelectFilter::make('grade_level_id')
                    ->label('Grade level')
                    ->options(GradeLevel::query()->orderBy('sort_order')->pluck('name', 'id')),
                SelectFilter::make('status')->options(EnrollmentStatus::class),
                SelectFilter::make('load_type')->label('Load')->options(LoadType::class),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            SubjectsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEnrollments::route('/'),
            'create' => CreateEnrollment::route('/create'),
            'view' => ViewEnrollment::route('/{record}'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
