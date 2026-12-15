<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\EdtrReport;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Services\EdtrReportService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Table;
use Illuminate\Pagination\Paginator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class EdtrReports extends Page implements HasTable
{
    use InteractsWithTable;

    public const GROUP = 'Statistics & Reports';

    protected static ?string $slug = 'edtr/statistics-reports';

    #[Locked]
    public EdtrReport $report;

    public array $data = [];

    #[Locked]
    public array $appliedFilters = [];

    public static function canAccess(): bool
    {
        return collect(EdtrReport::cases())->contains(fn (EdtrReport $report): bool => self::canAccessReport($report));
    }

    public static function canAccessReport(EdtrReport $report): bool
    {
        return $report->dtrFormat() ? Edtr::canAccessScreen('print-dtr')
            : PageAccess::allowsPage($report->permissionKey()) && (bool) auth()->user()?->can($report->abilities());
    }

    public static function getNavigationItems(): array
    {
        $children = [];
        foreach (EdtrReport::cases() as $report) {
            if (! self::canAccessReport($report)) {
                continue;
            }

            $route = $report->dtrFormat() ? Edtr::class : self::class;
            $parameters = ['report' => $report->value] + ($report->dtrFormat() ? ['screen' => 'print-dtr'] : []);
            $children[] = NavigationItem::make($report->label())->url($route::getUrl($parameters))
                ->isActiveWhen(fn (): bool => original_request()->routeIs($route::getRouteName()) && original_request()->query('report') === $report->value);
        }

        return $children === [] ? [] : [
            NavigationItem::make(self::GROUP)->group('Edtr')->sort(30)->icon(Heroicon::OutlinedChartBarSquare)
                ->extraAttributes(['data-edtr-section' => true])->childItems($children),
        ];
    }

    public function mount(): void
    {
        $selection = request()->query('report');
        $report = is_string($selection) ? EdtrReport::tryFrom($selection) : null;
        abort_unless($report !== null && ! $report->dtrFormat(), 404);
        $this->report = $report;
        $this->hydrate();
        $this->appliedFilters = EdtrReport::defaults();
        $this->filtersForm->fill($this->appliedFilters);
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccessReport($this->report), 403);
    }

    public function getTitle(): string
    {
        return $this->report->label();
    }

    public function getSubheading(): ?string
    {
        return $this->report->description();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('filtersForm')])->livewireSubmitHandler('applyReportFilters')
                ->footer([Actions::make([
                    Action::make('applyReportFilters')
                        ->label(in_array($this->report, [EdtrReport::Recompute, EdtrReport::RecomputeWithLeave], true) ? 'Recompute preview' : 'Apply filters')
                        ->submit('applyReportFilters'),
                ])]),
            EmbeddedTable::make(),
        ]);
    }

    public function filtersForm(Schema $schema): Schema
    {
        $filters = [];
        if ($this->report !== EdtrReport::Holidays) {
            $filters[] = EmployeeResource::employeePicker('employee_id', includeArchived: true, forEditing: false)->label('Employee ID or name');
            $filters[] = Select::make('department_id')->label('Office / department')->placeholder('All offices')->searchable()
                ->options(fn (): array => Department::withTrashed()->orderBy('name')->pluck('name', 'id')->all());
        }

        return $schema->statePath('data')->components([
            Section::make('Report filters')->columns(['default' => 1, 'sm' => 2, 'xl' => 4])->schema([
                DatePicker::make('from')->required(),
                DatePicker::make('through')->required()->afterOrEqual('from'),
                ...$filters,
            ]),
        ]);
    }

    public function applyReportFilters(): void
    {
        $this->hydrate();
        $input = $this->filtersForm->getState();
        try {
            $this->appliedFilters = $this->report->filters($input);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(
                fn (array $messages, string $key): array => ['data.'.$key => $messages],
            )->all());
        }
        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('printReport')->label('Print report')->icon(Heroicon::OutlinedPrinter)
            ->url(fn (): string => route('documents.edtr-report', ['report' => $this->report->value, ...$this->appliedFilters]), shouldOpenInNewTab: true)];
    }

    public function table(Table $table): Table
    {
        return $table->records(function (int|string $page, int|string $recordsPerPage): Paginator {
            $this->hydrate();
            $page = max(1, (int) $page);
            $perPage = max(1, (int) $recordsPerPage);
            $rows = app(EdtrReportService::class)->rows($this->report, $this->appliedFilters)
                ->skip(($page - 1) * $perPage)->take($perPage + 1)->values()->all();

            return new Paginator($rows, $perPage, $page);
        })->paginated([25, 50, 100])->paginationMode(PaginationMode::Simple)
            ->emptyStateHeading('No matching records')
            ->columns(collect($this->report->columns())->map(fn (string $label, string $field): TextColumn => TextColumn::make($field)
                ->label($label)->wrap()->placeholder('—'))->values()->all());
    }
}
