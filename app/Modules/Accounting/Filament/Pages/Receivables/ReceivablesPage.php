<?php

namespace App\Modules\Accounting\Filament\Pages\Receivables;

use App\Modules\Accounting\Services\ReceivablesService;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Section;
use App\Modules\Registrar\Models\Term;
use App\Support\Filament\InSidebarSection;
use App\Support\Forms\YearSemesterPicker;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * A page of Fees & Assessment > Receivables: filters (semester, department, course, year level, section) on top,
 * a Print button for the PDF of the same filters, then the report. Needs its page access and fees.view.
 */
abstract class ReceivablesPage extends Page
{
    use InSidebarSection;

    protected static string|UnitEnum|null $navigationGroup = 'Fees & Assessment';

    protected static ?string $navigationParentItem = 'Receivables';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('fees.view');
    }

    public function mount(): void
    {
        $this->form->fill(['term_id' => Term::current()?->id, ...$this->defaults()]);
    }

    /** @return array<string, mixed> initial values of the page's own fields */
    protected function defaults(): array
    {
        return [];
    }

    /** The blade view of the report. */
    abstract protected function reportView(): string;

    /** @return array<string, mixed> */
    abstract protected function reportData(ReceivablesService $receivables): array;

    /** Route name of the PDF (given the filters as its query). */
    abstract protected function printRoute(): string;

    protected function printLabel(): string
    {
        return 'Print';
    }

    /** @return array<int, mixed> the page's own fields, after the common filters */
    protected function extraFields(): array
    {
        return [];
    }

    /** @return array<string, mixed> the filters, as ReceivablesService::filtersFrom reads them */
    public function filters(): array
    {
        return ReceivablesService::filtersFrom($this->data ?? []);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('print')->label($this->printLabel())->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (): string => route($this->printRoute(), $this->filters()), shouldOpenInNewTab: true),
            ])->alignEnd(),
            View::make($this->reportView())->viewData(fn () => $this->reportData(app(ReceivablesService::class))),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 4])->schema([...$this->filterFields(), ...$this->extraFields()]),
        ]);
    }

    /** @return array<int, mixed> */
    protected function filterFields(): array
    {
        [$year, $semester] = YearSemesterPicker::make('term_id', YearSemesterPicker::terms());
        $reset = fn (Set $set) => [$set('program_id', null), $set('grade_level_id', null), $set('section_id', null)];

        return [
            $year,
            $semester->live()->afterStateUpdated(fn (Set $set) => $set('section_id', null)),
            Select::make('department')->label('Department')->placeholder('All departments')->live()
                ->options(collect(Department::cases())->mapWithKeys(fn (Department $d) => [$d->value => $d->getLabel()])->all())
                ->afterStateUpdated($reset),
            Select::make('program_id')->label('Course')->placeholder('All courses')->live()->searchable()
                ->options(fn (Get $get) => Program::query()
                    ->when($get('department'), fn ($q, $department) => $q->where('department', $department))
                    ->orderBy('code')->get()
                    ->mapWithKeys(fn (Program $p) => [$p->id => trim($p->code.($p->major ? ' - '.$p->major : ''))]))
                ->afterStateUpdated(fn (Set $set) => $set('section_id', null)),
            Select::make('grade_level_id')->label('Year / grade level')->placeholder('All levels')->live()
                ->options(fn (Get $get) => GradeLevel::query()
                    ->when($get('department'), fn ($q, $department) => $q->where('department', $department))
                    ->orderBy('sort_order')->pluck('name', 'id'))
                ->afterStateUpdated(fn (Set $set) => $set('section_id', null)),
            Select::make('section_id')->label('Section')->placeholder('All sections')->live()->searchable()
                ->options(fn (Get $get) => Section::query()
                    ->when(Term::query()->find($get('term_id'))?->school_year_id, fn ($q, $year) => $q->where('school_year_id', $year))
                    ->when($get('program_id'), fn ($q, $program) => $q->where('program_id', $program))
                    ->when($get('grade_level_id'), fn ($q, $level) => $q->where('grade_level_id', $level))
                    ->orderBy('name')->pluck('name', 'id')),
        ];
    }
}
