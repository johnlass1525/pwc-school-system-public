<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Registrar\Enums\ClassSchedule as CurriculumClass;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Enrollment > Reports > Class Lists, like the old system's REPORTS - CLASS LISTS PAGE: pick the course, major, year
 * level, school year and term, then the subject and section (or all sections) to see the class's instructor, room,
 * location and schedule and the students officially enrolled in it (validated on ID Validation, unless students not
 * validated are included): student ID, last name, first name, MI, course code, major, year level and gender, sorted by
 * up to four fields; all students, or only those without / with a final grade. Students are listed only once a subject
 * and a section (or all sections) are picked. Print gives the list as a PDF.
 */
class ClassLists extends EnrollmentReport
{
    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Class Lists';

    protected static ?string $title = 'Class lists';

    protected static ?string $slug = 'reports/class-lists';

    /** @var array<string, string> sort field => label */
    public const SORTS = ['student_no' => 'Student ID', 'last_name' => 'Last name', 'first_name' => 'First name', 'middle_name' => 'Middle name',
        'sex' => 'Gender', 'year_level' => 'Year level', 'course' => 'Course'];

    /** @var array<string, mixed> */
    public ?array $criteria = [];

    /** Enrolled students' subjects still carried (not dropped or withdrawn). */
    public static function carried(): Builder
    {
        return EnrollmentSubject::query()
            ->with(['enrollment.student', 'enrollment.term', 'enrollment.section', 'enrollment.gradeLevel', 'enrollment.program', 'enrollment.curriculum', 'subject', 'section'])
            ->whereHas('enrollment', fn (Builder $e) => $e->where('status', EnrollmentStatus::Enrolled))
            ->where(fn (Builder $q) => $q->whereNull('remark')->orWhereNotIn('remark', SubjectRemark::dropped()));
    }

    /** The section the subject is taken in: its own section, else the student's section. */
    public static function sectionName(EnrollmentSubject $line): ?string
    {
        return $line->section?->name ?? $line->enrollment->section?->name;
    }

    public function mount(): void
    {
        $term = Term::current();
        $this->getSchema('criteriaForm')->fill([
            'school_year_id' => $term?->school_year_id ?? SchoolYear::current()?->id,
            'term_type' => $term?->type?->value,
            'sort_direction' => 'asc',
            'sort' => ['last_name', 'first_name', null, null],
            'grades' => 'all',
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getSchema('criteriaForm'),
            EmbeddedTable::make(),
        ]);
    }

    public function criteriaForm(Schema $schema): Schema
    {
        $resetClass = fn (Set $set) => [$set('subject_id', null), $set('section_id', null)];

        return $schema->statePath('criteria')->components([
            SchemaSection::make()->schema([
                Checkbox::make('include_unvalidated')->label('Display Students in the class but not validated.')->live(),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('program_id')->label('Course')->placeholder('All courses')->searchable()->live()
                        ->options(fn () => Program::query()->orderBy('code')->get()->mapWithKeys(fn (Program $p) => [$p->id => "{$p->code} ({$p->name})"])->all())
                        ->afterStateUpdated(function (Set $set) use ($resetClass) {
                            $set('major', null);
                            $set('grade_level_id', null);
                            $resetClass($set);
                        }),
                    Select::make('major')->placeholder('All majors')->live()
                        ->options(fn (Get $get) => Curriculum::query()->when($get('program_id'), fn (Builder $q, $id) => $q->where('program_id', $id))
                            ->whereNotNull('major')->where('major', '!=', '')->distinct()->orderBy('major')->pluck('major', 'major')->all())
                        ->afterStateUpdated($resetClass),
                    Select::make('grade_level_id')->label('Year Level')->placeholder('All year levels')->live()
                        ->options(fn (Get $get) => GradeLevel::query()
                            ->when(Program::query()->find($get('program_id'))?->department, fn (Builder $q, $department) => $q->where('department', $department))
                            ->orderBy('sort_order')->pluck('name', 'id')->all())
                        ->afterStateUpdated($resetClass),
                ]),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('school_year_id')->label('SY')->required()->live()
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                        ->afterStateUpdated($resetClass),
                    Select::make('term_type')->label('Term')->placeholder('All terms')->live()
                        ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all())
                        ->afterStateUpdated($resetClass),
                ]),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('subject_id')->label('Subject Code')->placeholder('All subjects')->searchable()->live()
                        ->options(fn () => Subject::query()->whereIn('id', $this->lines(withClass: false)->select('enrollment_subjects.subject_id'))
                            ->orderBy('code')->get()->mapWithKeys(fn (Subject $s) => [$s->id => "{$s->code} ({$s->name})"])->all())
                        ->afterStateUpdated(fn (Set $set) => $set('section_id', null)),
                    Select::make('section_id')->label('Section')->placeholder('Select a section')->live()
                        ->visible(fn (Get $get) => filled($get('subject_id')))
                        ->options(fn () => ['all' => 'View student in all section']
                            + Section::query()->whereIn('id', $this->sectionIds())->orderBy('name')->pluck('name', 'id')->all()),
                ]),
                Text::make(fn (Get $get) => filled($get('subject_id')) ? 'Description : '.Subject::query()->find($get('subject_id'))?->name : '')
                    ->visible(fn (Get $get) => filled($get('subject_id'))),
                Text::make(fn () => $this->classInfo())->visible(fn (Get $get) => filled($get('subject_id'))),
                Grid::make(['default' => 1, 'md' => 5])->schema([
                    Select::make('sort_direction')->label('Sort List By')->live()->selectablePlaceholder(false)
                        ->options(['asc' => 'Ascending', 'desc' => 'Descending']),
                    ...collect(range(0, 3))->map(fn (int $i) => Select::make("sort.{$i}")->label($i === 0 ? 'Then by' : ' ')->placeholder('None')->live()
                        ->options(self::SORTS))->all(),
                ]),
                Radio::make('grades')->hiddenLabel()->inline()->live()
                    ->options(['all' => 'Show all student', 'without_final' => 'Show student without Final grade', 'with_final' => 'Show student with Final grade']),
            ]),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->shown())
            ->modifyQueryUsing(fn (Builder $query) => $this->sorted($query))
            ->heading('LIST OF STUDENTS OFFICIALLY ENROLLED')
            ->description(fn () => $this->classPicked() ? 'TOTAL STUDENTS ENROLLED IN THIS CLASS : '.$this->shown()->count() : null)
            ->paginated([25, 50, 100, 'all'])->defaultPaginationPageOption(50)
            ->emptyStateHeading(fn () => $this->classPicked() ? 'No students in this class' : 'Select the subject and section')
            ->emptyStateDescription(fn () => ! $this->classPicked() ? 'The students are listed once a subject and a section (or all sections) are picked.'
                : (($this->criteria['include_unvalidated'] ?? false) ? null
                : 'Only students validated on ID Validation are listed. Tick "Display Students in the class but not validated" to see the rest.'))
            ->columns([
                TextColumn::make('enrollment.student.student_no')->label('Student ID')->searchable(),
                TextColumn::make('enrollment.student.last_name')->label('Lastname')->formatStateUsing(fn ($state) => mb_strtoupper((string) $state))->searchable(),
                TextColumn::make('enrollment.student.first_name')->label('Firstname')->formatStateUsing(fn ($state) => mb_strtoupper((string) $state))->searchable(),
                TextColumn::make('mi')->label('MI')->alignCenter()
                    ->state(fn (EnrollmentSubject $record) => mb_strtoupper(mb_substr((string) $record->enrollment->student->middle_name, 0, 1))),
                TextColumn::make('course_code')->label('Course Code')
                    ->state(fn (EnrollmentSubject $record) => self::courseCode($record)),
                TextColumn::make('section_name')->label('Section')->state(fn (EnrollmentSubject $record) => self::sectionName($record))->placeholder('-')
                    ->visible(fn () => ($this->criteria['section_id'] ?? null) === 'all'),
                TextColumn::make('enrollment.curriculum.major')->label('Major')->placeholder(''),
                TextColumn::make('year_level')->label('Year Level')->alignCenter()
                    ->state(fn (EnrollmentSubject $record) => self::yearLevel($record->enrollment->gradeLevel)),
                TextColumn::make('gender')->label('Gender')->alignCenter()
                    ->state(fn (EnrollmentSubject $record) => mb_strtoupper(mb_substr((string) ($record->enrollment->student->sex?->value ?? ''), 0, 1))),
            ]);
    }

    /** The class's lines matching the course, major, year level, term, subject, section, validation and grade choices. */
    private function lines(bool $withClass = true): Builder
    {
        $c = $this->criteria ?? [];

        return self::carried()
            ->whereHas('enrollment', fn (Builder $e) => $e
                ->when(! ($c['include_unvalidated'] ?? false), fn (Builder $q) => $q->whereNotNull('id_validated_at'))
                ->when($c['program_id'] ?? null, fn (Builder $q, $id) => $q->where('program_id', $id))
                ->when($c['grade_level_id'] ?? null, fn (Builder $q, $id) => $q->where('grade_level_id', $id))
                ->when($c['major'] ?? null, fn (Builder $q, $major) => $q->whereHas('curriculum', fn (Builder $q) => $q->where('major', $major)))
                ->whereHas('term', fn (Builder $t) => $t
                    ->when($c['school_year_id'] ?? null, fn (Builder $q, $id) => $q->where('school_year_id', $id))
                    ->when($c['term_type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type))))
            ->when($withClass, fn (Builder $query) => $query
                ->when($c['subject_id'] ?? null, fn (Builder $q, $id) => $q->where('enrollment_subjects.subject_id', $id))
                ->when(is_numeric($c['section_id'] ?? null) ? (int) $c['section_id'] : null, fn (Builder $q, $id) => $q->where(fn (Builder $w) => $w->where('enrollment_subjects.section_id', $id)
                    ->orWhere(fn (Builder $o) => $o->whereNull('enrollment_subjects.section_id')->whereHas('enrollment', fn (Builder $e) => $e->where('section_id', $id)))))
                ->when(($c['grades'] ?? 'all') === 'without_final', fn (Builder $q) => $q->whereNull('enrollment_subjects.final_grade'))
                ->when(($c['grades'] ?? 'all') === 'with_final', fn (Builder $q) => $q->whereNotNull('enrollment_subjects.final_grade')));
    }

    /** A subject and a section (or all sections) are picked. */
    private function classPicked(): bool
    {
        return filled($this->criteria['subject_id'] ?? null) && filled($this->criteria['section_id'] ?? null);
    }

    /** The class list: nothing until a subject and a section (or all sections) are picked. */
    private function shown(): Builder
    {
        return $this->lines()->when(! $this->classPicked(), fn (Builder $q) => $q->whereRaw('1 = 0'));
    }

    /** Order by the chosen fields (up to four), ascending or descending. */
    private function sorted(Builder $query): Builder
    {
        $direction = ($this->criteria['sort_direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $student = fn (string $column) => Student::query()->select("students.{$column}")
            ->join('enrollments', 'enrollments.student_id', '=', 'students.id')->whereColumn('enrollments.id', 'enrollment_subjects.enrollment_id')->limit(1);
        $sorts = collect($this->criteria['sort'] ?? [])->filter(fn ($field) => isset(self::SORTS[$field]))->unique();

        foreach ($sorts as $field) {
            $query->orderBy(match ($field) {
                'year_level' => GradeLevel::query()->select('grade_levels.sort_order')->join('enrollments', 'enrollments.grade_level_id', '=', 'grade_levels.id')
                    ->whereColumn('enrollments.id', 'enrollment_subjects.enrollment_id')->limit(1),
                'course' => Program::query()->select('programs.code')->join('enrollments', 'enrollments.program_id', '=', 'programs.id')
                    ->whereColumn('enrollments.id', 'enrollment_subjects.enrollment_id')->limit(1),
                default => $student($field),
            }, $direction);
        }

        return $query->orderBy('enrollment_subjects.id');
    }

    /** @return list<int> sections the chosen subject is taken in */
    private function sectionIds(): array
    {
        $criteria = $this->criteria;
        $this->criteria['section_id'] = null;
        $lines = $this->lines()->get(['enrollment_subjects.id', 'enrollment_subjects.section_id', 'enrollment_subjects.enrollment_id']);

        $this->criteria = $criteria;

        return $lines->map(fn (EnrollmentSubject $line) => $line->section_id ?? $line->enrollment?->section_id)->filter()->unique()->values()->all();
    }

    /** "Instructor : ... · Room : ... · Location : ... · Schedule : ..." for the chosen subject and section. */
    private function classInfo(): string
    {
        $c = $this->criteria ?? [];
        if (blank($c['subject_id'] ?? null)) {
            return '';
        }
        $sectionIds = is_numeric($c['section_id'] ?? null) ? [(int) $c['section_id']] : $this->sectionIds();
        $schedules = ClassSchedule::query()->with(['room', 'instructor'])
            ->where('subject_id', $c['subject_id'])->whereIn('section_id', $sectionIds)
            ->whereHas('term', fn (Builder $t) => $t->when($c['school_year_id'] ?? null, fn (Builder $q, $id) => $q->where('school_year_id', $id))
                ->when($c['term_type'] ?? null, fn (Builder $q, $type) => $q->where('type', $type)))
            ->get();
        if ($schedules->isEmpty()) {
            return 'Not scheduled on the class program.';
        }
        $join = fn ($values) => $values->filter()->unique()->implode(', ') ?: 'TBA';

        return collect([
            'Instructor : '.$join($schedules->map(fn (ClassSchedule $s) => $s->instructor?->full_name)),
            'Room Number : '.$join($schedules->map(fn (ClassSchedule $s) => $s->room?->code)),
            'Location : '.$join($schedules->map(fn (ClassSchedule $s) => collect([$s->room?->building, $s->room?->floor])->filter()->implode(', '))),
            'Schedule : '.$join($schedules->map(fn (ClassSchedule $s) => $s->days ? $s->schedule_text : null)),
        ])->implode('  ·  ');
    }

    /** "BSIT", or "BSIT - EP" for an evening-program curriculum. */
    private static function courseCode(EnrollmentSubject $line): string
    {
        $code = $line->enrollment->program?->code ?? $line->enrollment->gradeLevel?->department?->getLabel() ?? '';

        return $line->enrollment->curriculum?->class_schedule === CurriculumClass::Evening ? "{$code} - EP" : $code;
    }

    /** "1" for 1st Year, "11" for Grade 11; the name when it has no number. */
    private static function yearLevel(?GradeLevel $level): string
    {
        return preg_match('/\d+/', (string) $level?->name, $m) ? $m[0] : (string) $level?->name;
    }

    /** @return array<string, mixed> */
    protected function printPayload(): array
    {
        $c = $this->criteria ?? [];
        $subject = filled($c['subject_id'] ?? null) ? Subject::query()->find($c['subject_id']) : null;

        return [
            ...parent::printPayload(),
            'subtitle' => collect([
                SchoolYear::query()->find($c['school_year_id'] ?? null)?->name,
                filled($c['term_type'] ?? null) ? TermType::from($c['term_type'])->getLabel() : null,
                Program::query()->find($c['program_id'] ?? null)?->code,
                $c['major'] ?? null,
                GradeLevel::query()->find($c['grade_level_id'] ?? null)?->name,
                $subject ? "{$subject->code} - {$subject->name}" : null,
                is_numeric($c['section_id'] ?? null) ? Section::query()->find($c['section_id'])?->name : (($c['section_id'] ?? null) === 'all' ? 'All sections' : null),
                $subject ? $this->classInfo() : null,
                'Total students: '.$this->shown()->count(),
            ])->filter()->implode(' · '),
        ];
    }
}
