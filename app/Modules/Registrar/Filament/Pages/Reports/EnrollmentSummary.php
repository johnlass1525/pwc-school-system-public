<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentReportService;
use App\Support\Filament\InSidebarSection;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use UnitEnum;

/** Reports > Enrollment Summary: enrolled students by year level and course (male, female, total, block, irregular). */
class EnrollmentSummary extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport;

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Enrollment Summary';

    protected static ?string $title = 'Enrollment summary';

    protected static ?string $slug = 'reports/enrollment-summary';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $this->form->fill(['school_year_id' => SchoolYear::current()?->id, 'semester' => Term::current()?->type->value]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'md' => 3])->schema([
                Select::make('school_year_id')->label('School year')
                    ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all())
                    ->live(),
                Select::make('semester')->label('Semester')->placeholder('Whole school year')
                    ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all())
                    ->helperText('College counts per semester; Pre-Nursery to Grade 10 and Senior High are under Full year.')
                    ->live(),
            ]),
            View::make('registrar::reports.enrollment-summary')->viewData(fn () => $this->summaryData()),
        ]);
    }

    /** @return array<string, mixed> the view's data for the chosen filters */
    private function summaryData(): array
    {
        return [
            'summary' => ($year = $this->data['school_year_id'] ?? null)
                ? app(EnrollmentReportService::class)->enrollmentSummary((int) $year, TermType::tryFrom((string) ($this->data['semester'] ?? '')))
                : null,
        ];
    }

    protected function printPayload(): array
    {
        return ['subtitle' => ($y = SchoolYear::query()->whereKey($this->data['school_year_id'] ?? 0)->value('name'))
            ? $y.' · '.(TermType::tryFrom((string) ($this->data['semester'] ?? ''))?->getLabel() ?? 'Whole school year') : '', 'view' => 'registrar::reports.enrollment-summary', 'data' => $this->summaryData()];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }
}
