<?php

namespace App\Modules\Registrar\Filament\Pages;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Filament\Resources\Enrollments\EnrollmentResource;
use App\Modules\Registrar\Models\EnrollmentSubject;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Subject;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\GradingService;
use BackedEnum;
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
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Encode one grading period for one subject of one section, the whole class at once.
 */
class EncodeGrades extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static ?int $navigationSort = 30;

    protected static ?string $title = 'Encode grades';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<int, array{student: string, original: ?float}> enrollment_subject_id => row */
    public array $rows = [];

    public static function canAccess(): bool
    {
        return \App\Modules\Accounts\Support\PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.grades');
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
                SchemaSection::make()
                    ->schema([
                        ToggleButtons::make('level')
                            ->label('Encode grades for')
                            ->options(collect(self::LEVELS)->map(fn (array $level) => $level['label'])->all())
                            ->inline()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($state) => $this->chooseLevel($state)),
                    ]),
                SchemaSection::make()
                    ->columns(6)
                    ->visible(fn (Get $get) => filled($get('level')))
                    ->schema([
                        ...\App\Support\Forms\YearSemesterPicker::tap(\App\Support\Forms\YearSemesterPicker::make('term_id', \App\Support\Forms\YearSemesterPicker::terms(
                            filter: fn (Term $term, Get $get) => $this->levelAccepts($get('level'), $term))),
                            fn (Select $term) => $term
                                ->label(fn (Get $get) => $get('level') === 'basic' ? 'Term' : 'Semester')
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn () => $this->resetFrom('term_id'))),
                        Select::make('section_id')
                            ->label('Section')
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
                            ->label('Subject')
                            ->options(fn (Get $get) => $this->subjectOptions($get('term_id'), $get('section_id'), $get('subject_term')))
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn () => $this->loadRows()),
                        Select::make('period')
                            ->label('Grading period')
                            ->options(fn (Get $get) => $this->periodOptions($get('section_id')))
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn () => $this->loadRows()),
                    ]),

                SchemaSection::make('Grades')
                    ->description(fn () => $this->scaleHint())
                    ->visible(fn () => $this->rows !== [])
                    // A closure, so the inputs follow $this->rows after loadRows() in the same request.
                    ->schema(fn () => [
                        Grid::make(['default' => 1, 'md' => 2, 'xl' => 3])->schema(
                            collect($this->rows)->map(fn (array $row, int $id) => TextInput::make("grades.{$id}")
                                ->label($row['student'])
                                ->numeric()
                                ->step($this->usesPoints() ? 0.25 : ($this->section()?->gradeLevel->department->usesPointScale() ? 0.01 : 1))
                                ->hint($row['original'] !== null ? 'recorded' : null)
                                ->hintColor('gray'))
                                ->values()
                                ->all()
                        ),
                        TextInput::make('change_reason')
                            ->label('Reason for changing recorded grades')
                            ->helperText('Required only if you change a grade that was already recorded. Saved to the audit log.')
                            ->maxLength(255),
                    ]),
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
                            ->visible(fn () => $this->rows !== []),
                    ]),
                ]),
        ]);
    }

    public function save(GradingService $grading): void
    {
        $state = $this->form->getState();
        $grades = $state['grades'] ?? [];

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
            ->where('enrollments.section_id', $sectionId)
            ->where('enrollments.status', EnrollmentStatus::Enrolled)
            ->whereNull('enrollments.deleted_at')
            ->where('enrollment_subjects.subject_id', $subjectId)
            ->where(fn ($q) => $q->whereNull('enrollment_subjects.remark')->orWhereNotIn('enrollment_subjects.remark', SubjectRemark::dropped()))
            ->orderByDesc('students.sex')
            ->orderBy('students.last_name')
            ->orderBy('students.first_name')
            ->with(['enrollment.student', 'grades' => fn ($q) => $q->where('period', $period)])
            ->get();

        $grades = [];
        foreach ($subjects as $es) {
            $original = $es->grades->first()?->grade;
            $this->rows[$es->id] = [
                'student' => "{$es->enrollment->student->full_name} ({$es->enrollment->student->student_no})",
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
        $this->data[\App\Support\Forms\YearSemesterPicker::yearField('term_id')] = $termId ? Term::with('schoolYear')->find($termId)?->schoolYear->name : null;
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

        return Section::query()
            ->with('gradeLevel')
            ->where('school_year_id', $term->school_year_id)
            ->whereHas('gradeLevel', fn ($q) => $q->whereIn('department', $this->departmentsOf($level)))
            ->whereHas('enrollments', fn ($q) => $q->where('term_id', $term->id))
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

        return Subject::query()
            ->whereIn('id', EnrollmentSubject::query()
                ->join('enrollments', 'enrollments.id', '=', 'enrollment_subjects.enrollment_id')
                ->where('enrollments.term_id', $termId)
                ->where('enrollments.section_id', $sectionId)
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
