<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Services\EnrollmentReportService;
use App\Support\Filament\InSidebarSection;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use UnitEnum;

/** Reports > Summary of Stud From Prev School: students by the school they came from (last school attended). */
class PreviousSchoolSummary extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Summary of Stud From Prev School';

    protected static ?string $title = 'Summary of students from previous school';

    protected static ?string $slug = 'reports/previous-schools';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $this->form->fill(['school_year_id' => SchoolYear::current()?->id]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 3])->schema([
                Select::make('school_year_id')->label('Admitted in school year')->placeholder('All students')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                    ->live(),
            ]),
            View::make('registrar::reports.previous-schools')->viewData(fn () => $this->summaryData()),
        ]);
    }

    /** @return array<string, mixed> the view's data for the chosen filters */
    private function summaryData(): array
    {
        return ['rows' => app(EnrollmentReportService::class)->previousSchools(($year = $this->data['school_year_id'] ?? null) ? (int) $year : null)];
    }

    protected function printPayload(): array
    {
        return ['subtitle' => ($y = SchoolYear::query()->whereKey($this->data['school_year_id'] ?? 0)->value('name')) ? 'Admitted in '.$y : 'All students', 'view' => 'registrar::reports.previous-schools', 'data' => $this->summaryData()];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }
}
