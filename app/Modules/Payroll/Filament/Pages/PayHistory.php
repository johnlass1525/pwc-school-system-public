<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\PayHistoryService;
use App\Support\Filament\InSidebarSection;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ToggleButtons;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Payroll > Pay History: breakdown of earnings and deductions over a range of months, by employee or by item. */
class PayHistory extends Page
{
    use InSidebarSection;

    public const VIEWS = ['employee' => 'By employee', 'item' => 'By item'];

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?string $navigationParentItem = 'Reports';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Pay History';

    protected static ?string $title = 'Pay History';

    protected static ?string $slug = 'payroll/pay-history';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('payroll.view');
    }

    public function mount(): void
    {
        $this->form->fill(['view' => 'employee', 'from' => self::defaultFrom(), 'to' => today()->format('Y-m'), 'employee_id' => null, 'item' => null]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Grid::make(4)->schema([
                ToggleButtons::make('view')->label('Show')->options(self::VIEWS)->inline()->required()->live(),
                Select::make('from')->label('From')->options(fn () => self::monthOptions())->required()->live()->selectablePlaceholder(false),
                Select::make('to')->label('To')->options(fn () => self::monthOptions())->required()->live()->selectablePlaceholder(false),
                Select::make('employee_id')->label('Employee')->placeholder('All personnel')->searchable()->live()
                    ->visible(fn (Get $get) => $get('view') !== 'item')
                    ->options(fn () => Employee::query()->whereIn('id', PayrollLine::query()->select('employee_id'))
                        ->orderBy('last_name')->orderBy('first_name')->get()
                        ->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->employee_no} · {$e->full_name}"])->all()),
                Select::make('item')->label('Earning or deduction')->searchable()->live()->placeholder('Choose an item')
                    ->visible(fn (Get $get) => $get('view') === 'item')
                    ->options(fn (Get $get) => app(PayHistoryService::class)->itemOptions((string) $get('from'), (string) $get('to'))),
            ]),
        ]);
    }

    /** @return array{view: string, from: string, to: string, employee_id: int|null, item: string|null} */
    public function filters(): array
    {
        return [
            'view' => ($this->data['view'] ?? 'employee') === 'item' ? 'item' : 'employee',
            'from' => (string) ($this->data['from'] ?? self::defaultFrom()),
            'to' => (string) ($this->data['to'] ?? today()->format('Y-m')),
            'employee_id' => filled($this->data['employee_id'] ?? null) ? (int) $this->data['employee_id'] : null,
            'item' => filled($this->data['item'] ?? null) ? (string) $this->data['item'] : null,
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
            Actions::make([
                Action::make('print')->label('Print')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn () => route('payroll-documents.pay-history', array_filter($this->filters(), fn ($v) => $v !== null)), shouldOpenInNewTab: true),
                Action::make('excel')->label('Export to Excel')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->url(fn () => route('payroll-documents.pay-history-excel', array_filter($this->filters(), fn ($v) => $v !== null))),
            ]),
            View::make('payroll::pay-history')->viewData(fn () => self::reportData($this->filters())),
        ]);
    }

    /**
     * @param  array{view: string, from: string, to: string, employee_id: int|null, item: string|null}  $filters
     * @return array{view: string, report: array<string, mixed>}
     */
    public static function reportData(array $filters): array
    {
        $service = app(PayHistoryService::class);

        return [
            'view' => $filters['view'],
            'report' => $filters['view'] === 'item'
                ? $service->byItem($filters['item'], $filters['from'], $filters['to'])
                : $service->byEmployee($filters['employee_id'], $filters['from'], $filters['to']),
        ];
    }

    /** Default From month: last month (with To this month, the range is last month to this month). */
    public static function defaultFrom(): string
    {
        return today()->startOfMonth()->subMonthNoOverflow()->format('Y-m');
    }

    /**
     * Months from January of the first payroll year to December of this year (or the last payroll's year): "YYYY-MM" => "Month YYYY".
     *
     * @return array<string, string>
     */
    public static function monthOptions(): array
    {
        $first = (int) (PayrollRun::query()->min('period_year') ?: today()->year);
        $last = max(today()->year, (int) (PayrollRun::query()->max('period_year') ?: today()->year));
        $options = [];
        for ($month = Carbon::create(min($first, (int) substr(self::defaultFrom(), 0, 4)), 1, 1); $month->year <= $last; $month->addMonth()) {
            $options[$month->format('Y-m')] = $month->format('F Y');
        }

        return $options;
    }
}
