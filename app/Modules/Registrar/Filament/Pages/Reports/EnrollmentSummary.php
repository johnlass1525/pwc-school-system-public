<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentReportService;
use App\Support\Filament\InSidebarSection;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Reports > Enrollment Summary, like the old system's SUMMARY REPORT ON ENROLMENT PAGE: school year and term, optionally
 * only students enrolled by a specific date or only foreign students, grouped by course program (the course's
 * classification, e.g. BACCALAUREATE) or by college; per course and major, male / female / total for each year level and
 * the total. Generate Report shows it; Print gives it as a PDF.
 */
class EnrollmentSummary extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport {
        getHeaderActions as printHeaderActions;
    }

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

    /** @var array<string, mixed>|null the criteria of the last Generate Report */
    public ?array $generated = null;

    public function mount(): void
    {
        $term = Term::current();
        $this->form->fill([
            'school_year_id' => $term?->school_year_id ?? SchoolYear::current()?->id,
            'semester' => $term?->type->value,
            'use_date' => false,
            'as_of' => today()->toDateString(),
            'foreign_only' => false,
            'group_by' => 'program',
        ]);
    }

    public function generate(): void
    {
        $this->generated = $this->form->getState();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('school_year_id')->label('School year')->required()
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all()),
                    Select::make('semester')->label('Term')->placeholder('Whole school year')
                        ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all())
                        ->helperText('College counts per semester; Pre-Nursery to Grade 10 and Senior High are under Full year.'),
                    Actions::make([Action::make('generateReport')->label('Generate Report')->action(fn () => $this->generate())])
                        ->verticallyAlignEnd(),
                ]),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Checkbox::make('use_date')->label('Enrollment Summary for a specific date')->live(),
                    DatePicker::make('as_of')->label('Enrolled on or before')->maxDate(today())
                        ->visible(fn (Get $get) => (bool) $get('use_date'))->required(fn (Get $get) => (bool) $get('use_date')),
                ]),
                Checkbox::make('foreign_only')->label('Show only Foreign Student.'),
                Radio::make('group_by')->hiddenLabel()->inline()->required()
                    ->options(['program' => 'Group by Course Program', 'college' => 'Group by College']),
            ]),
            View::make('registrar::reports.enrollment-summary')->viewData(fn () => $this->summaryData()),
        ]);
    }

    /** @return array{groupLabel: string, groups: list<array<string, mixed>>|null} the view's data for the last Generate Report */
    private function summaryData(): array
    {
        $c = $this->generated;

        return [
            'groupLabel' => ($c['group_by'] ?? 'program') === 'college' ? 'College' : 'Course Program',
            'groups' => filled($c['school_year_id'] ?? null) ? app(EnrollmentReportService::class)->enrolmentSummaryReport(
                (int) $c['school_year_id'],
                TermType::tryFrom((string) ($c['semester'] ?? '')),
                ($c['use_date'] ?? false) ? ($c['as_of'] ?? null) : null,
                (bool) ($c['foreign_only'] ?? false),
                ($c['group_by'] ?? 'program') === 'college' ? 'college' : 'program',
            ) : null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return collect($this->printHeaderActions())->each(fn ($action) => $action->visible(fn () => $this->generated !== null))->all();
    }

    protected function printPayload(): array
    {
        $c = $this->generated ?? [];
        $subtitle = collect([
            SchoolYear::query()->whereKey($c['school_year_id'] ?? 0)->value('name'),
            TermType::tryFrom((string) ($c['semester'] ?? ''))?->getLabel() ?? 'Whole school year',
            ($c['use_date'] ?? false) && filled($c['as_of'] ?? null) ? 'Enrolled as of '.Carbon::parse($c['as_of'])->format('F j, Y') : null,
            ($c['foreign_only'] ?? false) ? 'Foreign students only' : null,
        ])->filter()->implode(' · ');

        return ['subtitle' => $subtitle, 'landscape' => true, 'view' => 'registrar::reports.enrollment-summary', 'data' => [...$this->summaryData(), 'print' => true]];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }
}
