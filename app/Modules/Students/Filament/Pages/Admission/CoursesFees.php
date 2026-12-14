<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Accounting\Services\AssessmentService;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Admission > Courses Fees (old system's "Course Fee"): the estimated assessment of a course for a year level and
 * semester. Pick the course (and major), year level, S.Y. / semester, old student or not, and the curriculum year;
 * Proceed lists that semester's curriculum subjects, each ticked, with lec / lab units, subject fee (units × tuition
 * rate), hands-on / lab fee and total; unticking a subject leaves it out. Total assessment = tuition + misc + other
 * charges, by the same fee rules as the real assessment (AssessmentService::estimate), nothing saved.
 */
class CoursesFees extends AdmissionPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Courses Fees';

    protected static ?string $title = 'Course Fee';

    protected static ?string $slug = 'admission/courses-fees';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array{program_id: int, grade_level_id: int, term_id: int, curriculum_id: ?int, old: bool}|null the inputs of the last Proceed */
    public ?array $shown = null;

    /** @var array<int, int> subject ids unticked in the list */
    public array $unticked = [];

    public function mount(): void
    {
        $term = Term::current();
        $this->form->fill(['school_year_id' => $term?->school_year_id ?? SchoolYear::query()->latest('id')->value('id'), 'term_id' => $term?->id, 'old' => false]);
    }

    public function form(Schema $schema): Schema
    {
        $programs = fn (?string $name) => Program::query()->where('name', $name)->orderBy('major')->get();

        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 2])->schema([
                Grid::make(1)->schema([
                    Select::make('course')->label('Course')->searchable()->required()->live()
                        ->options(fn () => Program::query()->whereIn('department', [Department::College, Department::SeniorHigh])
                            ->where('is_active', true)->orderBy('name')->pluck('name', 'name')->all())
                        ->afterStateUpdated(function (?string $state, Set $set) use ($programs) {
                            $list = $programs($state);
                            $program = $list->count() === 1 ? $list->first() : null;
                            $set('program_id', $program?->id);
                            $set('grade_level_id', null);
                            $set('curriculum_id', $program ? Curriculum::query()->where('program_id', $program->id)->orderByDesc('effective_school_year')->value('id') : null);
                        }),
                    Select::make('program_id')->label('Major')->live()->required()
                        ->visible(fn (Get $get) => $programs($get('course'))->count() > 1)
                        ->options(fn (Get $get) => $programs($get('course'))->mapWithKeys(fn (Program $p) => [$p->id => $p->major ?: "{$p->code} (no major)"])->all())
                        ->afterStateUpdated(fn (?string $state, Set $set) => $set('curriculum_id',
                            $state ? Curriculum::query()->where('program_id', $state)->orderByDesc('effective_school_year')->value('id') : null)),
                    Grid::make(['default' => 1, 'sm' => 3])->schema([
                        Select::make('grade_level_id')->label('Year')->required()
                            ->options(fn (Get $get) => ($p = Program::query()->find($get('program_id')))
                                ? GradeLevel::query()->where('department', $p->department)->orderBy('sort_order')->pluck('name', 'id')->all() : []),
                        Select::make('school_year_id')->label('S.Y.')->required()->live()
                            ->options(fn () => SchoolYear::query()->orderByDesc('name')->pluck('name', 'id')->all())
                            ->afterStateUpdated(fn (Set $set) => $set('term_id', null)),
                        Select::make('term_id')->label('Term')->required()
                            ->options(fn (Get $get) => Term::query()->where('school_year_id', $get('school_year_id'))->orderBy('id')->get()
                                ->mapWithKeys(fn (Term $t) => [$t->id => $t->type?->getLabel() ?? $t->name])->all()),
                    ]),
                    Checkbox::make('old')->label('Old student?'),
                ]),
                Grid::make(1)->schema([
                    Select::make('curriculum_id')->label('Cur. Year')
                        ->helperText('Curriculum year (new applicant, please select the latest C.Y.)')
                        ->options(fn (Get $get) => Curriculum::query()->where('program_id', $get('program_id'))->orderByDesc('effective_school_year')->get()
                            ->mapWithKeys(fn (Curriculum $c) => [$c->id => trim(($c->effective_school_year ? str_replace('-', ' - ', $c->effective_school_year) : $c->label).($c->is_active ? '' : ' (closed)'))])->all()),
                ]),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('proceed')->label('Proceed')->icon(Heroicon::OutlinedArrowRight)->action(fn () => $this->proceed()),
            ]),
            View::make('students::admission.courses-fees')->viewData(fn () => ['estimate' => $this->estimate()]),
        ]);
    }

    public function proceed(): void
    {
        $data = $this->form->getState();
        // Read the course from the page data: the Major field is hidden (left out of the state) when the course has one.
        $this->shown = [
            'program_id' => (int) $this->data['program_id'], 'grade_level_id' => (int) $data['grade_level_id'], 'term_id' => (int) $data['term_id'],
            'curriculum_id' => isset($data['curriculum_id']) ? (int) $data['curriculum_id'] : null, 'old' => (bool) ($data['old'] ?? false),
        ];
        $this->unticked = [];
    }

    public function toggleSubject(int $subjectId): void
    {
        $this->unticked = in_array($subjectId, $this->unticked, true)
            ? array_values(array_diff($this->unticked, [$subjectId]))
            : [...$this->unticked, $subjectId];
    }

    /** @return array<string, mixed>|null the list and totals for the last Proceed */
    public function estimate(): ?array
    {
        if (! $this->shown) {
            return null;
        }
        $term = Term::query()->with('schoolYear')->find($this->shown['term_id']);
        $level = GradeLevel::query()->find($this->shown['grade_level_id']);
        $program = Program::query()->find($this->shown['program_id']);
        if (! $term || ! $level || ! $program) {
            return null;
        }
        $curriculum = $this->shown['curriculum_id'] ? Curriculum::query()->find($this->shown['curriculum_id']) : null;
        $subjects = CurriculumSubject::query()->with('subject')->for($level, $term->type, $curriculum)->get()
            ->pluck('subject')->filter()->unique('id')->values();
        $chosen = $subjects->reject(fn ($s) => in_array($s->id, $this->unticked, true))->values();
        $estimate = app(AssessmentService::class)->estimate($term, $program, $level, $chosen, $this->shown['old']);

        return [
            'heading' => 'Estimated Assessment For '.($term->type?->getLabel() ?? $term->name).', '.str_replace('-', ' - ', (string) $term->schoolYear?->name),
            'subjects' => $subjects,
            'unticked' => $this->unticked,
            'fees' => $estimate['subjects'],
            'units' => $chosen->sum(fn ($s) => (float) $s->units),
            'total' => $estimate['gross'],
            'lines' => $estimate['lines'],
            'old' => $this->shown['old'],
            'course' => trim("{$program->code} ".($curriculum ? '· '.$curriculum->label : '')),
        ];
    }
}
