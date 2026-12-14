<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Filament\Resources\Programs\ProgramResource;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentPrintService;
use App\Modules\Registrar\Services\EnrollmentReportService;
use App\Modules\Students\Enums\EntryStatus;
use App\Support\Filament\InSidebarSection;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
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
 * Enrollment > Reports > Summary of Stud From Prev School, like the old system's SUMMARY REPORT OF ENROLLEE FROM
 * PREVIOUS SCHOOL page: school year and term, Enrollment Summary for a specific date, Status (entry status) and
 * Classification (course classification). Proceed shows the enrollees by the school they came from (male, female,
 * total, from public school); "View / print detailed report" breaks each school down by course and year level;
 * "Print report (per student)" prints every student with their previous school.
 */
class PreviousSchoolSummary extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport {
        getHeaderActions as printHeaderActions;
    }

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Summary of Stud From Prev School';

    protected static ?string $title = 'Summary report of enrollee from previous school';

    protected static ?string $slug = 'reports/previous-schools';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** @var array<string, mixed>|null the criteria of the last Proceed */
    public ?array $criteria = null;

    /** "summary" or "detailed" */
    public string $mode = 'summary';

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    public function mount(): void
    {
        $term = Term::current();
        $this->form->fill([
            'school_year_id' => $term?->school_year_id ?? SchoolYear::current()?->id,
            'term_type' => $term?->type?->value,
            'use_date' => false,
            'as_of' => today()->toDateString(),
            'status' => null,
            'classification' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make()->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('school_year_id')->label('School year')->required()
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all()),
                    Select::make('term_type')->label('Term')->placeholder('Whole school year')
                        ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all()),
                    Actions::make([Action::make('proceed')->label('Proceed')->action(fn () => $this->proceed())])->verticallyAlignEnd(),
                ]),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Checkbox::make('use_date')->label('Enrollment Summary for a specific date')->live(),
                    DatePicker::make('as_of')->label('Enrolled on or before')->maxDate(today())
                        ->visible(fn (Get $get) => (bool) $get('use_date'))->required(fn (Get $get) => (bool) $get('use_date')),
                ]),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('status')->label('Status')->placeholder('ALL')
                        ->options(collect(EntryStatus::cases())->mapWithKeys(fn (EntryStatus $s) => [$s->value => $s->getLabel()])->all()),
                    Select::make('classification')->label('Classification')->placeholder('All programs')
                        ->options(array_combine(ProgramResource::CLASSIFICATIONS, ProgramResource::CLASSIFICATIONS)),
                ]),
                Actions::make([
                    Action::make('printPerStudent')->label('Print report (per student)')->link()->color('danger')
                        ->action(fn () => $this->printPerStudent()),
                    Action::make('detailed')->label('View / print detailed report')->link()->color('danger')
                        ->action(fn () => $this->showDetailed()),
                ])->alignBetween(),
            ]),
            View::make('registrar::reports.previous-schools')->viewData(fn () => $this->reportData()),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    public function proceed(): void
    {
        $this->criteria = $this->form->getState();
        $this->mode = 'summary';
    }

    /** View / print detailed report: each previous school broken down by course and year level. */
    public function showDetailed(): void
    {
        $this->proceed();
        $this->mode = 'detailed';
    }

    /** @return list<array<string, mixed>> the students for the criteria of the last Proceed */
    private function students(): array
    {
        return $this->criteria === null ? [] : app(EnrollmentReportService::class)->previousSchoolEnrollees($this->criteria);
    }

    /** @return array{mode: string, rows: list<array<string, mixed>>|null, detail: array<string, list<array<string, mixed>>>|null} */
    private function reportData(): array
    {
        if ($this->criteria === null) {
            return ['mode' => $this->mode, 'rows' => null, 'detail' => null];
        }
        $students = collect($this->students());
        $count = fn ($group) => [
            'male' => $group->where('sex', 'M')->count(),
            'female' => $group->where('sex', 'F')->count(),
            'total' => $group->count(),
            'public' => $group->where('public', true)->count(),
        ];

        return [
            'mode' => $this->mode,
            'rows' => $students->groupBy('school')->map(fn ($group, $school) => ['school' => $school, ...$count($group)])
                ->sortBy([['total', 'desc'], ['school', 'asc']])->values()->all(),
            'detail' => $this->mode === 'detailed'
                ? $students->groupBy('school')->map(fn ($group) => $group->groupBy('course')->map(fn ($c, $course) => ['course' => $course, ...$count($c)])
                    ->sortKeys()->values()->all())->sortKeys()->all()
                : null,
        ];
    }

    private function subtitle(): string
    {
        $c = $this->criteria ?? [];

        return collect([
            SchoolYear::query()->whereKey($c['school_year_id'] ?? 0)->value('name'),
            TermType::tryFrom((string) ($c['term_type'] ?? ''))?->getLabel() ?? 'Whole school year',
            ($c['use_date'] ?? false) && filled($c['as_of'] ?? null) ? 'Enrolled as of '.Carbon::parse($c['as_of'])->format('F j, Y') : null,
            EntryStatus::tryFrom((string) ($c['status'] ?? ''))?->getLabel(),
            $c['classification'] ?? null,
        ])->filter()->implode(' · ');
    }

    /** Print every student of the criteria with the school they came from. */
    public function printPerStudent(): void
    {
        $this->proceed();
        $url = route('documents.enrollment-report', app(EnrollmentPrintService::class)->remember([
            'title' => 'Enrollees from previous school (per student)',
            'subtitle' => $this->subtitle(),
            'landscape' => true,
            'columns' => ['Student ID', 'Student Name', 'Gender', 'Course and Year Level', 'Status', 'Public School'],
            'rows' => collect($this->students())->map(fn (array $s) => ['group' => $s['school'], 'cells' => [
                $s['student_no'], $s['name'], $s['sex'], $s['course'], $s['status'], $s['public'] ? 'Yes' : '',
            ]])->all(),
        ]));
        $this->js('window.open('.json_encode($url).', "_blank")');
        Notification::make()->success()->title('Printout ready')
            ->actions([Action::make('open')->label('Open PDF')->url($url, shouldOpenInNewTab: true)])->send();
    }

    protected function getHeaderActions(): array
    {
        return collect($this->printHeaderActions())->each(fn ($action) => $action->visible(fn () => $this->criteria !== null))->all();
    }

    /** @return array<string, mixed> */
    protected function printPayload(): array
    {
        return ['subtitle' => $this->subtitle(), 'view' => 'registrar::reports.previous-schools', 'data' => $this->reportData()];
    }
}
