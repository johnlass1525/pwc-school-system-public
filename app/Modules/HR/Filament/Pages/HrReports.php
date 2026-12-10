<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\HrReport;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Enums\PersonnelScreen;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Services\HrReportService;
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
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class HrReports extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'hr-reports';

    #[Locked]
    public HrReport $report = HrReport::Manpower;

    /** @var array<string, mixed> */
    public array $data = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $appliedFilters = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('hr.view') && PageAccess::allows(static::class) && EmployeeResource::canSeeSensitive();
    }

    public static function canAccessReport(HrReport $report): bool
    {
        return auth()->user()?->can('hr.view') && PageAccess::allowsPage('hr.reports.'.$report->value) && EmployeeResource::canSeeSensitive();
    }

    public static function getNavigationItems(): array
    {
        $links = [];
        foreach (HrReport::cases() as $report) {
            if (! self::canAccessReport($report)) {
                continue;
            }

            $links[] = NavigationItem::make($report->label())
                ->url(self::getUrl(['report' => $report->value]))
                ->activeWhen(fn (): bool => original_request()->routeIs(self::getRouteName())
                    && original_request()->query('report', HrReport::Manpower->value) === $report->value);
        }

        return [
            NavigationItem::make('Reports and Statistics')->group('HR')->sort(50)
                ->icon(Heroicon::OutlinedChartBar)
                ->extraAttributes(['data-sidebar-section' => 'hr-reports'])
                ->childItems($links),
        ];
    }

    public function mount(): void
    {
        $value = request()->query('report', HrReport::Manpower->value);
        $report = is_string($value) ? HrReport::tryFrom($value) : null;
        abort_if($report === null, 404);

        $this->report = $report;
        $this->hydrate();
        $this->appliedFilters = $report->defaults();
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
        return match ($this->report) {
            HrReport::Separating => 'Employees whose recorded last day is today or later.',
            HrReport::Separated => 'Employees whose recorded last day has passed.',
            HrReport::Demographics, HrReport::Manpower => 'Based on active employee records.',
            HrReport::LeaveSummary => 'Balances for eligible employees. The leave year runs from June 1 through May 31.',
            HrReport::GovernmentIds => 'Government and retirement numbers on file for active employees.',
            HrReport::Trainings => 'The date filters use the training start date.',
            HrReport::Supervisory => 'Active employees and their direct supervisors from Manage Team.',
            default => null,
        };
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('filtersForm')])->livewireSubmitHandler('applyReportFilters')
                ->footer([Actions::make([
                    Action::make('applyReportFilters')->label('Apply filters')->submit('applyReportFilters'),
                    Action::make('clearReportFilters')->label('Clear filters')->color('gray')->action(fn () => $this->clearReportFilters()),
                ])->key('reportFilterActions')]),
            EmbeddedTable::make(),
        ]);
    }

    public function filtersForm(Schema $schema): Schema
    {
        $fields = [
            Select::make('department_id')->label('Office / department')->placeholder('All offices')->searchable()
                ->options(fn (): array => Department::withTrashed()->orderBy('name')->pluck('name', 'id')->all()),
        ];

        if ($this->report->usesEmployeeFilter()) {
            $fields[] = EmployeeResource::employeePicker('employee_id', includeArchived: true, forEditing: false);
        }

        if ($this->report === HrReport::Supervisory) {
            $fields[] = EmployeeResource::employeePicker('supervisor_id', includeArchived: true, forEditing: false)
                ->label('Direct supervisor');
        }

        if ($this->report->usesDateRange()) {
            $fields[] = DatePicker::make('from')->label('From date')->rule('date_format:Y-m-d');
            $fields[] = DatePicker::make('through')->label('Through date')->rule('date_format:Y-m-d')->afterOrEqual('from');
        }

        if ($this->report->usesLeaveTypeFilter()) {
            $fields[] = Select::make('leave_type_id')->label('Leave type')->placeholder('All leave types')->searchable()
                ->options(fn (): array => LeaveType::withTrashed($this->report === HrReport::LeaveApplications)
                    ->orderBy('name')->pluck('name', 'id')->all());
        }

        if ($this->report === HrReport::LeaveSummary) {
            $fields[] = TextInput::make('year')->label('Leave start year')->integer()->minValue(2000)->maxValue(2100)->required();
        }

        if ($this->report === HrReport::LeaveApplications) {
            $fields[] = Select::make('status')->label('Status')->placeholder('All statuses')->options(LeaveStatus::class);
        }

        return $schema->statePath('data')->components([
            Section::make('Report filters')->columns(['default' => 1, 'sm' => 2, 'xl' => 4])->schema($fields),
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
        $this->appliedFilters = $this->report->defaults();
        $this->filtersForm->fill($this->appliedFilters);
        $this->resetValidation();
        $this->resetResults();
    }

    private function resetResults(): void
    {
        $this->resetPage();
        $this->flushCachedTableRecords();
    }

    protected function getHeaderActions(): array
    {
        return [
            ...($this->report === HrReport::EmployeeRelations && PersonnelMaintenance::canAccessScreen(PersonnelScreen::Relations) ? [
                Action::make('manageCases')->label('Manage employee relations cases')->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->url(fn (): string => PersonnelMaintenance::getUrl([
                        'screen' => PersonnelScreen::Relations->value, 'employee' => $this->appliedFilters['employee_id'] ?? null,
                    ])),
            ] : []),
            Action::make('printReport')->label('Print report')->icon(Heroicon::OutlinedPrinter)
                ->url(fn (): string => route('documents.hr-report', ['report' => $this->report->value, ...$this->appliedFilters]), shouldOpenInNewTab: true),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (int|string $page, int|string $recordsPerPage): LengthAwarePaginator {
                $this->hydrate();

                return app(HrReportService::class)->paginate($this->report, $this->appliedFilters, (int) $page, max(1, (int) $recordsPerPage));
            })
            ->paginated([25, 50, 100])
            ->emptyStateHeading('No matching records')
            ->columns(collect($this->report->columns())
                ->map(fn (string $label, string $field): TextColumn => TextColumn::make($field)->label($label)->wrap()->placeholder('—'))
                ->values()->all());
    }
}
