<?php

namespace App\Modules\Registrar\Filament\Pages\Reports;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Filament\Pages\Concerns\PrintsEnrollmentReport;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Services\EnrollmentReportService;
use App\Support\Filament\InSidebarSection;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use OwenIt\Auditing\Models\Audit;
use UnitEnum;

/**
 * Enrollment > Reports > Enrollment Add/Drop/Advised by Information, like the old system's REPORTS - STUDENT LIST
 * ADD/DROPPED/ADVISED page: SY / term, college, course and student ID, then Show Advised / Show Added / Show Dropped.
 * One row per subject, grouped by college: ID number, student name, course and year level, advised by, advised date,
 * subject code and status, plus dropped by and date dropped for dropped subjects. Rows per page; Print.
 */
class EnrollmentActivity extends Page
{
    use InSidebarSection;
    use PrintsEnrollmentReport {
        getHeaderActions as printHeaderActions;
    }

    protected static string|UnitEnum|null $navigationGroup = 'Enrollment';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Enrollment Add/Drop/Advised by Information';

    protected static ?string $title = 'Enrollment add / drop / advised by';

    protected static ?string $slug = 'reports/enrollment-add-drop-advised';

    protected string $view = 'registrar::enrollment-activity';

    public const SHOWS = ['advised' => 'Show Advised', 'added' => 'Show Added', 'dropped' => 'Show Dropped'];

    public const HEADINGS = [
        'advised' => 'LIST OF STUDENTS WHO WERE ADVISED SUBJECT(S)',
        'added' => 'LIST OF STUDENTS WHO ADDED SUBJECT(S)',
        'dropped' => 'LIST OF STUDENTS WHO DROPPED SUBJECT(S)',
    ];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public int|string $perPage = 40;

    public int $page = 1;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('registrar.view');
    }

    /** The user who saved the enrollment (the adviser), from the audit log. */
    public static function advisedBy(Enrollment $enrollment): ?string
    {
        return Audit::query()->where('auditable_type', $enrollment->getMorphClass())->where('auditable_id', $enrollment->id)
            ->where('event', 'created')->first()?->user?->name;
    }

    public function mount(): void
    {
        $term = Term::current();
        $this->form->fill([
            'school_year_id' => $term?->school_year_id ?? SchoolYear::current()?->id,
            'term_type' => $term?->type?->value ?? TermType::FirstSemester->value,
            'department' => null,
            'program_id' => null,
            'student_no' => null,
            'show' => 'advised',
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $toFirstPage = fn () => $this->page = 1;

        return $schema->statePath('data')->components([
            Section::make()->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('school_year_id')->label('SY')->required()->live()->afterStateUpdated($toFirstPage)
                        ->options(fn () => SchoolYear::query()->orderByDesc('starts_on')->pluck('name', 'id')->all()),
                    Select::make('term_type')->label('Term')->required()->live()->selectablePlaceholder(false)->afterStateUpdated($toFirstPage)
                        ->options(collect(TermType::cases())->mapWithKeys(fn (TermType $t) => [$t->value => $t->getLabel()])->all()),
                    Actions::make([Action::make('refresh')->label('Refresh')->icon('heroicon-o-arrow-path')->link()->action($toFirstPage)])
                        ->verticallyAlignEnd(),
                ]),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('department')->label('College')->placeholder('ALL')->live()
                        ->afterStateUpdated(fn (Set $set) => [$set('program_id', null), $this->page = 1])
                        ->options(collect(Department::cases())->mapWithKeys(fn (Department $d) => [$d->value => $d->getLabel()])->all()),
                    Select::make('program_id')->label('Course')->placeholder('ALL')->searchable()->live()->afterStateUpdated($toFirstPage)
                        ->options(fn (Get $get) => Program::query()->when($get('department'), fn ($q, $d) => $q->where('department', $d))
                            ->orderBy('code')->pluck('code', 'id')->all()),
                    TextInput::make('student_no')->label('Student ID')->placeholder('Search by student ID or name')->live(debounce: 600)->afterStateUpdated($toFirstPage),
                ]),
                Radio::make('show')->hiddenLabel()->inline()->required()->live()->afterStateUpdated($toFirstPage)->options(self::SHOWS),
            ]),
        ]);
    }

    public function show(): string
    {
        return array_key_exists($this->data['show'] ?? null, self::SHOWS) ? $this->data['show'] : 'advised';
    }

    /** @return list<array<string, string>> every row for the criteria */
    public function rows(): array
    {
        return app(EnrollmentReportService::class)->addDropAdvised($this->data ?? [], $this->show());
    }

    /** @return array{rows: list<array<string, string>>, total: int, pages: int} the rows of the current page */
    public function pageOf(array $rows): array
    {
        $total = count($rows);
        $perPage = $this->perPage === 'all' ? max($total, 1) : max((int) $this->perPage, 1);
        $pages = max((int) ceil($total / $perPage), 1);
        $this->page = min(max($this->page, 1), $pages);

        return ['rows' => array_slice($rows, ($this->page - 1) * $perPage, $perPage), 'total' => $total, 'pages' => $pages];
    }

    public function updatedPerPage(): void
    {
        $this->page = 1;
    }

    public function goToPage(int $page): void
    {
        $this->page = $page;
    }

    protected function getHeaderActions(): array
    {
        return $this->printHeaderActions();
    }

    /** @return array<string, mixed> */
    protected function printPayload(): array
    {
        $dropped = $this->show() === 'dropped';
        $c = $this->data ?? [];

        return [
            'subtitle' => collect([
                self::HEADINGS[$this->show()],
                SchoolYear::query()->whereKey($c['school_year_id'] ?? 0)->value('name'),
                TermType::tryFrom((string) ($c['term_type'] ?? ''))?->getLabel(),
                filled($c['department'] ?? null) ? Department::tryFrom($c['department'])?->getLabel() : null,
                filled($c['program_id'] ?? null) ? Program::query()->whereKey($c['program_id'])->value('code') : null,
            ])->filter()->implode(' · '),
            'landscape' => true,
            'columns' => ['ID Number', 'Student Name', 'Course and Year Level', 'Advised By', 'Advised Date', 'Subject Code', 'Subject Status',
                ...($dropped ? ['Dropped By', 'Date Dropped'] : [])],
            'rows' => collect($this->rows())->map(fn (array $r) => ['group' => $r['college'], 'cells' => [
                $r['student_no'], $r['name'], $r['course'], $r['advised_by'], $r['advised_on'], $r['code'], $r['status'],
                ...($dropped ? [$r['dropped_by'], $r['dropped_on']] : []),
            ]])->all(),
        ];
    }
}
