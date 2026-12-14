<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Models\Fee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * Admission > Courses Curriculum (old system's "Courses Curriculum Maintenance with Lab Fee"): pick the program
 * (department), course, major and curriculum year; Proceed shows that curriculum as the prospectus: year → semester →
 * subjects with hours, units and prerequisites, plus each subject's hands-on / lab fee for the current school year.
 * Read only; curricula are kept on Registrar > Curriculum.
 */
class CoursesCurriculum extends AdmissionPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Courses Curriculum';

    protected static ?string $title = 'Courses Curriculum';

    protected static ?string $slug = 'admission/courses-curriculum';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** The curriculum shown by the last Proceed. */
    public ?int $shownCurriculumId = null;

    public function mount(): void
    {
        $this->form->fill(['department' => Department::College->value]);
    }

    /** @return Collection<int, Program> the courses of the department with that name (one per major) */
    private static function programsNamed(?string $department, ?string $name): Collection
    {
        return Program::query()->where('department', $department)->where('name', $name)->orderBy('major')->get();
    }

    private static function latestCurriculumId(?int $programId): ?int
    {
        return $programId ? Curriculum::query()->where('program_id', $programId)->orderByDesc('effective_school_year')->value('id') : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('department')->label('Programs')->required()->live()->selectablePlaceholder(false)
                        ->options(fn () => collect(Department::cases())->filter(fn (Department $d) => $d->requiresProgram())
                            ->mapWithKeys(fn (Department $d) => [$d->value => $d === Department::College ? 'Baccalaureate (College)' : $d->getLabel()])->all())
                        ->afterStateUpdated(function (Set $set) {
                            $set('course', null);
                            $set('program_id', null);
                            $set('curriculum_id', null);
                        }),
                    Select::make('course')->label('Course')->required()->searchable()->live()->columnSpan(['md' => 2])
                        ->options(fn (Get $get) => Program::query()->where('department', $get('department'))->whereHas('curricula')
                            ->orderBy('name')->pluck('name', 'name')->all())
                        ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                            $programs = self::programsNamed($get('department'), $state);
                            $programId = $programs->count() === 1 ? $programs->first()->id : null;
                            $set('program_id', $programId);
                            $set('curriculum_id', self::latestCurriculumId($programId));
                        }),
                    Select::make('program_id')->label('Major')->required()->live()
                        ->visible(fn (Get $get) => self::programsNamed($get('department'), $get('course'))->count() > 1)
                        ->options(fn (Get $get) => self::programsNamed($get('department'), $get('course'))
                            ->mapWithKeys(fn (Program $p) => [$p->id => $p->major ?: "{$p->code} (no major)"])->all())
                        ->afterStateUpdated(fn (?string $state, Set $set) => $set('curriculum_id', self::latestCurriculumId($state ? (int) $state : null))),
                    Select::make('curriculum_id')->label('Curriculum year')->required()
                        ->options(fn (Get $get) => Curriculum::query()->where('program_id', $get('program_id'))->orderByDesc('effective_school_year')->get()
                            ->mapWithKeys(fn (Curriculum $c) => [$c->id => trim(($c->curriculum_year ?? $c->label)
                                .(Curriculum::query()->where('program_id', $c->program_id)->count() > 1 && $c->name ? " · {$c->name}" : '')
                                .($c->is_active ? '' : ' (closed)'))])->all()),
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
                Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->visible(fn () => $this->shownCurriculumId !== null && auth()->user()?->can('registrar.view'))
                    ->url(fn () => route('documents.prospectus', $this->shownCurriculumId), shouldOpenInNewTab: true),
            ]),
            Section::make(fn () => 'Curriculum')
                ->visible(fn () => $this->shownCurriculum() !== null)
                ->description(fn () => 'Lab fee: hands-on / laboratory fees per subject, S.Y. '.(SchoolYear::current()?->name ?? '-').'.')
                ->schema([
                    View::make('registrar::filament.prospectus')
                        ->viewData(fn () => ['curriculum' => $this->shownCurriculum(), 'labFees' => $this->labFees()]),
                ]),
        ]);
    }

    public function proceed(): void
    {
        $this->form->getState(); // validates
        $this->shownCurriculumId = (int) $this->data['curriculum_id'];
    }

    private function shownCurriculum(): ?Curriculum
    {
        return $this->shownCurriculumId ? Curriculum::query()->with('program')->find($this->shownCurriculumId) : null;
    }

    /**
     * Hands-on / lab fee of each subject of the curriculum, current school year: the per-subject fees covering it,
     * from the course's own list when it has one in that category, else the "all courses" list.
     *
     * @return array<int, float> subject id => fee
     */
    public function labFees(): array
    {
        $curriculum = $this->shownCurriculum();
        $year = SchoolYear::current();
        if (! $curriculum || ! $year) {
            return [];
        }
        $department = $curriculum->program?->department ?? $curriculum->department;
        $fees = Fee::query()->where('school_year_id', $year->id)->where('is_active', true)->where('basis', FeeBasis::PerSubject)
            ->where('pay_at_cashier', false)->where('is_optional', false)
            ->where(fn ($q) => $q->whereNull('department')->orWhere('department', $department?->value))
            ->where(fn ($q) => $q->whereNull('program_id')->orWhere('program_id', $curriculum->program_id))
            ->get();
        $ownCategories = $curriculum->program_id ? Fee::query()->where('school_year_id', $year->id)->where('is_active', true)
            ->where('program_id', $curriculum->program_id)->get(['category'])->map(fn (Fee $f) => $f->category->value)->unique()->all() : [];
        $fees = $fees->reject(fn (Fee $f) => $f->program_id === null && in_array($f->category->value, $ownCategories, true));

        return Subject::query()->whereIn('id', $curriculum->subjects()->pluck('subject_id'))->get()
            ->mapWithKeys(fn (Subject $s) => [$s->id => round((float) $fees->filter(fn (Fee $f) => $f->coversSubject($s))
                ->groupBy(fn (Fee $f) => mb_strtolower(trim($f->name)))
                ->sum(fn (Collection $same) => (float) $same->sortByDesc(fn (Fee $f) => ($f->program_id ? 4 : 0) + ($f->grade_level_id ? 2 : 0))->first()->amount), 2)])
            ->all();
    }
}
