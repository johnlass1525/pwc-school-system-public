<?php

namespace App\Modules\Registrar\Filament\Pages\ClassPrograms;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\FacultyLoadService;
use App\Support\Filament\InSidebarSection;
use App\Support\Forms\YearSemesterPicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Class Programs > Print Class Program: a section's class program for a semester (subjects with units, schedule,
 * room and instructor, in day and time order), to view and print.
 */
class PrintClassProgram extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Class Programs';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Print Class Program';

    protected static ?string $title = 'Class program';

    protected static ?string $slug = 'class-programs/print';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $this->form->fill(['section_id' => request()->integer('section') ?: null]);
    }

    private function term(): ?Term
    {
        return ($id = $this->data['term_id'] ?? null) ? Term::query()->find($id) : null;
    }

    private function section(): ?Section
    {
        return ($id = $this->data['section_id'] ?? null) ? Section::query()->with(['gradeLevel', 'program'])->find($id) : null;
    }

    /** @return array<string, mixed> */
    private function programData(): array
    {
        $term = $this->term();
        $section = $this->section();
        if (! $term || ! $section) {
            return ['section' => null];
        }

        $order = array_flip(array_keys(ClassSchedule::DAYS));
        $classes = ClassSchedule::query()->with(['subject', 'room', 'instructor'])
            ->where('term_id', $term->id)->where('section_id', $section->id)->get()
            ->sortBy(fn (ClassSchedule $s) => [$order[($s->days ?? ['S'])[0]] ?? 9, $s->time_from])
            ->values();

        return [
            'section' => $section, 'term' => $term, 'classes' => $classes,
            'units' => $classes->unique('subject_id')->sum(fn (ClassSchedule $s) => FacultyLoadService::classUnits($s->subject)),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 3])->schema([
                ...YearSemesterPicker::tap(YearSemesterPicker::make('term_id', YearSemesterPicker::terms()), fn (Select $term) => $term->live()),
                Select::make('section_id')->label('Section')
                    ->options(fn () => ($term = $this->term()) ? Section::query()->with('gradeLevel')
                        ->whereHas('schoolYear', fn ($y) => $y->whereKey($term->school_year_id))
                        ->whereIn('id', ClassSchedule::query()->where('term_id', $term->id)->select('section_id'))
                        ->orderBy('name')->get()->mapWithKeys(fn (Section $s) => [$s->id => "{$s->name} ({$s->typeLabel()}) · {$s->gradeLevel->name}"])->all() : [])
                    ->searchable()->live(),
            ]),
            View::make('registrar::class-programs.section')->viewData(fn () => $this->programData()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    protected function printPayload(): array
    {
        abort_unless($this->term() && $this->section(), 422, 'Choose the semester and section first.');

        return [
            'subtitle' => "{$this->section()->name} · {$this->term()->name}",
            'view' => 'registrar::class-programs.section',
            'data' => $this->programData(),
            'landscape' => true,
        ];
    }
}
