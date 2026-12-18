<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Models\User;
use App\Modules\Payroll\Enums\SupplyReport;
use App\Modules\Payroll\Services\SupplyPeriodReportService;
use App\Modules\Payroll\Services\SupplyReportService;
use App\Modules\Payroll\Services\SupplyReportTotals;
use App\Modules\Procurement\Filament\Pages\Procurement;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class SupplyReports extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'supply-reports';

    #[Locked]
    public SupplyReport $report = SupplyReport::Assets;

    /** @var array<string, mixed> */
    public array $data = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $appliedFilters = [];

    public static function canAccess(): bool
    {
        return array_any(SupplyReport::cases(), fn (SupplyReport $report): bool => self::canAccessReport($report));
    }

    public static function canAccessReport(SupplyReport $report, ?User $actor = null): bool
    {
        $actor ??= auth()->user();

        return $actor instanceof User && $report->canAccess($actor);
    }

    public static function navigation(string $section, string $group, int $sort): ?NavigationItem
    {
        $links = [];
        foreach (SupplyReport::cases() as $report) {
            if ($report->section() === $section && self::canAccessReport($report)) {
                $links[] = NavigationItem::make($report->label())->url(self::getUrl(['report' => $report->value]))
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(self::getRouteName())
                        && original_request()->query('report') === $report->value);
            }
        }

        return $links === [] ? null : NavigationItem::make($section)->group($group)->sort($sort)
            ->icon(Heroicon::OutlinedDocumentChartBar)->extraAttributes(['data-sidebar-section' => Str::slug($section)])
            ->isActiveWhen(fn (): bool => array_any($links, fn (NavigationItem $link): bool => $link->isActive()))
            ->childItems($links);
    }

    public static function getNavigationItems(): array
    {
        return array_values(array_filter([
            self::navigation(SupplyReport::INVENTORY, AssetInventory::GROUP, 5),
            Warehousing::canAccess() ? null : self::navigation(SupplyReport::WAREHOUSE, AssetInventory::GROUP, 20),
            self::navigation(SupplyReport::PROCUREMENT, Procurement::GROUP, 20),
        ]));
    }

    public function mount(): void
    {
        $requested = request()->query('report');
        $report = $requested === null
            ? array_find(SupplyReport::cases(), fn (SupplyReport $report): bool => self::canAccessReport($report))
            : (is_string($requested) ? SupplyReport::tryFrom($requested) : null);

        abort_if($report === null, 404);
        $this->report = $report;
        $this->hydrate();
        $this->appliedFilters = $report->defaultFilters();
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
        return $this->report->isSummary() ? $this->report->periodLabel($this->appliedFilters) : null;
    }

    public function getPageClasses(): array
    {
        return [
            ...parent::getPageClasses(),
            'pwc-supply-report',
            ...($this->report->isYearly() ? ['pwc-yearly-supply-report'] : []),
            ...($this->report->isDateRange() ? ['pwc-date-range-supply-report'] : []),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('filtersForm')])->livewireSubmitHandler('applyReportFilters')->footer([
                Actions::make([
                    Action::make('applyReportFilters')->label('Apply filters')->submit('applyReportFilters'),
                    Action::make('clearReportFilters')->label('Clear filters')->color('gray')->action($this->clearReportFilters(...)),
                ]),
            ]),
            EmbeddedTable::make(),
            View::make('payroll::supply-report-totals')->viewData(function (): array {
                if ($this->report->isSummary()) {
                    return [
                        'totals' => $this->periodSummary['totals'],
                        'totalsTitle' => $this->report->totalsTitle($this->appliedFilters),
                    ];
                }

                $query = app(SupplyReportService::class)->query($this->report, $this->appliedFilters, auth()->user());

                return ['totals' => app(SupplyReportTotals::class)->calculate($this->report, $query)];
            })->visible(fn (): bool => ! $this->report->hasMonthColumns()),
        ]);
    }

    public function filtersForm(Schema $schema): Schema
    {
        $fields = [];
        if ($this->report->isMonthly()) {
            $fields[] = Select::make('month')->label('Month')->required()->options(SupplyReport::MONTHS);
        }

        if ($this->report->isDateRange()) {
            $fields[] = DatePicker::make('from')->label('From')->required();
            $fields[] = DatePicker::make('through')->label('To')->required()->afterOrEqual('from');
        } elseif ($this->report->isSummary()) {
            $fields[] = TextInput::make('year')->label('Year')->integer()->minValue(1)->maxValue(9998)->required();
            if ($this->report->isQuarterly()) {
                $fields[] = Select::make('quarter')->label('Quarter')->required()->options(SupplyReport::QUARTERS);
            } elseif ($this->report->isSemiannual()) {
                $fields[] = Select::make('half')->label('Half')->required()->options(SupplyReport::HALVES);
            }
        } elseif ($this->report->dateColumn() !== null) {
            $fields[] = DatePicker::make('from')->label($this->report->dateLabel().' from');
            $fields[] = DatePicker::make('through')->label($this->report->dateLabel().' through');
        }

        foreach (app(SupplyReportService::class)->optionFilters($this->report, auth()->user()) as $key => $filter) {
            $fields[] = Select::make($key)->label($filter['label'])->options($filter['options'])->searchable();
        }

        return $schema->statePath('data')->components([
            Section::make('Report filters')->columns(['sm' => 2, 'xl' => 4])->schema($fields),
        ]);
    }

    public function applyReportFilters(): void
    {
        $this->hydrate();
        $this->appliedFilters = Validator::validate($this->filtersForm->getState(), $this->report->filterRules());
        $this->resetResults();
    }

    private function clearReportFilters(): void
    {
        $this->hydrate();
        $this->appliedFilters = $this->report->defaultFilters();
        $this->filtersForm->fill($this->appliedFilters);
        $this->resetValidation();
        $this->resetResults();
    }

    private function resetResults(): void
    {
        unset($this->periodSummary);
        if ($this->report->isQuarterly() || $this->report->isSemiannual() || $this->report->isDateRange()) {
            $this->resetTable();

            return;
        }

        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    protected function getHeaderActions(): array
    {
        $parameters = fn (): array => ['report' => $this->report->value, ...$this->appliedFilters];

        return [
            Action::make('printReport')->label('Print report')->icon(Heroicon::OutlinedPrinter)
                ->url(fn (): string => route('documents.supply-report', $parameters()), shouldOpenInNewTab: true),
            Action::make('exportExcel')->label('Export to Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->url(fn (): string => route('documents.supply-report-excel', $parameters())),
        ];
    }

    /**
     * @return array{
     *     rows: list<array<string, int|string|null>>,
     *     totals: list<array{label: string, unit: ?string, value: int|string}>
     * }
     */
    #[Computed]
    public function periodSummary(): array
    {
        return app(SupplyPeriodReportService::class)->summary($this->report, $this->appliedFilters, auth()->user());
    }

    public function table(Table $table): Table
    {
        $reports = app(SupplyReportService::class);
        $fields = $reports->fields($this->report, $this->appliedFilters);
        $currencyColumn = $this->report->currencyColumn();

        $table->emptyStateHeading('No matching records')
            ->columns(array_map(fn (string $label): TextColumn => TextColumn::make(Str::slug($label, '_'))
                ->label($label)->wrapHeader()->wrap()->placeholder('—')
                ->alignEnd($this->report->hasMonthColumns() && ! in_array($label, ['Metric', 'Unit'], true)), array_keys($fields)));

        if ($this->report->isSummary()) {
            return $table->paginated(false)->records(fn (): array => array_map(
                fn (array $row): array => $reports->summaryDisplayRow($this->report, $row, $fields),
                $this->periodSummary['rows'],
            ));
        }

        return $table->records(function (int|string $page, int|string $recordsPerPage) use ($reports, $fields, $currencyColumn): LengthAwarePaginator {
            $this->hydrate();

            return $reports->query($this->report, $this->appliedFilters, auth()->user())
                ->paginate(max(1, min(100, (int) $recordsPerPage)), page: max(1, (int) $page))
                ->through(fn (Model $record): array => $reports->row($record, $fields, $currencyColumn));
        })->paginated([25, 50, 100]);
    }
}
