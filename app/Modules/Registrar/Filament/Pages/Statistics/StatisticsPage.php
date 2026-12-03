<?php

namespace App\Modules\Registrar\Filament\Pages\Statistics;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentStatisticsService;
use App\Support\Filament\InSidebarSection;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Enrollment > Statistics (old system's STATISTICS menu): counts for a school year and semester (starting on the
 * current ones; "Whole school year" adds up every term). Each page names its view and the data it shows.
 */
abstract class StatisticsPage extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Statistics';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** The view under registrar::statistics. */
    abstract protected function statisticsView(): string;

    /** @return array<string, mixed> the view's data for the chosen school year and semester */
    abstract protected function statistics(EnrollmentStatisticsService $service, int $schoolYearId, ?TermType $semester): array;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $this->form->fill(['school_year_id' => SchoolYear::current()?->id, 'semester' => Term::current()?->type->value]);
    }

    /** @return array<string, string> */
    protected static function semesterOptions(): array
    {
        return collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all();
    }

    /** @return array<int, \Filament\Schemas\Components\Component> */
    protected function filterFields(): array
    {
        return [
            Select::make('school_year_id')->label('School year')
                ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                ->live(),
            Select::make('semester')->label('Semester')->placeholder('Whole school year')
                ->options(self::semesterOptions())
                ->helperText('College is counted per semester; Pre-Nursery to Grade 10 and Senior High under Full year.')
                ->live(),
        ];
    }

    /** @return array<string, mixed> */
    protected function viewData(): array
    {
        $year = $this->data['school_year_id'] ?? null;

        return $year ? $this->statistics(app(EnrollmentStatisticsService::class), (int) $year, TermType::tryFrom((string) ($this->data['semester'] ?? ''))) : [];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 4])->schema($this->filterFields()),
            View::make('registrar::statistics.'.$this->statisticsView())->viewData(fn () => $this->viewData()),
        ]);
    }

    /** Wide statistics print on landscape paper. */
    protected bool $printLandscape = false;

    /** Print the statistics shown, for the chosen school year and semester. */
    protected function printPayload(): array
    {
        $year = SchoolYear::query()->whereKey($this->data['school_year_id'] ?? 0)->value('name');
        $semester = TermType::tryFrom((string) ($this->data['semester'] ?? ''));

        return [
            'subtitle' => $year ? $year.' · '.($semester?->getLabel() ?? 'Whole school year') : '',
            'view' => 'registrar::statistics.'.$this->statisticsView(),
            'data' => $this->viewData(),
            'landscape' => $this->printLandscape,
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }
}
