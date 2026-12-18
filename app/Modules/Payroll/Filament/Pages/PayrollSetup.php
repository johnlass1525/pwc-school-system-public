<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\PayrollRate;
use App\Modules\Payroll\Services\PayrollRateService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Payroll > Payroll Setup: the SSS contribution table, PhilHealth, Pag-IBIG, the BIR withholding tax table, general
 * payroll settings and the loan cap. Each save is a new version from its effective date, so payroll of earlier periods keeps its
 * rates. Viewing needs payroll.view; saving and removing need payroll.setup.
 */
class PayrollSetup extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?int $navigationSort = 40;

    protected static ?string $navigationLabel = 'Payroll Setup';

    protected static ?string $title = 'Payroll Setup';

    protected static ?string $slug = 'payroll/setup';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    /** Fields entered as percents (stored as fractions). */
    private const PERCENTS = [
        'sss' => ['ee_rate', 'er_rate'],
        'philhealth' => ['rate'],
        'pagibig' => ['ee_rate', 'ee_rate_low', 'er_rate'],
        'peraa' => ['er_rate', 'ee_rate'],
        'general' => ['overtime_rate', 'consultant_thirteenth_month_tax'],
        'loans' => ['min_net_rate'],
    ];

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('payroll.view');
    }

    public static function canChange(): bool
    {
        return (bool) auth()->user()?->can('payroll.setup');
    }

    public function getSubheading(): ?string
    {
        return 'Government contribution and tax tables used to compute payroll. Saving makes new rates from the date you choose; payroll of earlier periods keeps the rates of its own period. Update them when SSS, PhilHealth, Pag-IBIG or the BIR issue new tables.';
    }

    public function mount(): void
    {
        $this->fillCurrent();
    }

    private function fillCurrent(): void
    {
        $rates = app(PayrollRateService::class);
        $data = [];
        foreach (array_keys(PayrollRate::KINDS) as $kind) {
            $settings = $rates->get($kind);
            foreach (self::PERCENTS[$kind] ?? [] as $key) {
                $settings[$key] = round((float) $settings[$key] * 100, 4);
            }
            if ($kind === 'tax') {
                $settings['brackets'] = array_map(fn (array $b) => [...$b, 'rate' => round((float) $b['rate'] * 100, 4)], $settings['brackets']);
            }
            $data[$kind] = [...$settings, 'effective_from' => today()->toDateString(), 'remarks' => null];
        }
        $this->form->fill($data);
    }

    public function form(Schema $schema): Schema
    {
        $money = fn (string $name, string $label) => TextInput::make($name)->label($label)->numeric()->required()->prefix('₱');
        $percent = fn (string $name, string $label) => TextInput::make($name)->label($label)->numeric()->required()->suffix('%')->minValue(0)->maxValue(100);

        return $schema->statePath('data')->disabled(fn () => ! self::canChange())->components([
            Tabs::make('tables')->persistTabInQueryString()->tabs([
                $this->tab('sss', 'SSS', [
                    Grid::make(4)->schema([
                        $money('msc_min', 'Minimum salary credit'), $money('msc_max', 'Maximum salary credit'), $money('msc_step', 'Salary credit step'),
                        $percent('ee_rate', 'Employee share'), $percent('er_rate', 'Employer share'),
                        $money('ec_low', 'EC (employer), MSC below threshold'), $money('ec_high', 'EC (employer), from threshold'), $money('ec_threshold', 'EC threshold (MSC)'),
                    ]),
                ], 'The monthly salary credit (MSC) is the compensation rounded to the step, between the minimum and maximum. The table below shows each range.'),
                $this->tab('philhealth', 'PhilHealth', [
                    Grid::make(3)->schema([$percent('rate', 'Premium rate (of monthly basic)'), $money('floor', 'Salary floor'), $money('ceiling', 'Salary ceiling')]),
                ], 'The premium is shared equally by employee and employer.'),
                $this->tab('pagibig', 'Pag-IBIG', [
                    Grid::make(3)->schema([
                        $money('max_salary', 'Maximum fund salary'), $percent('ee_rate', 'Employee share'), $percent('er_rate', 'Employer share'),
                        $percent('ee_rate_low', 'Employee share (low pay)'), $money('low_threshold', 'Low pay: monthly pay up to'),
                    ]),
                ], 'Shares are on the monthly pay up to the maximum fund salary.'),
                $this->tab('peraa', 'PERAA', [
                    Grid::make(4)->schema([
                        Toggle::make('enabled')->label('School is a PERAA member')->inline(false),
                        $percent('er_rate', 'School share (min. 4%)'),
                        $percent('ee_rate', 'Employee share (optional)'),
                        Toggle::make('ee_tax_exempt')->label('Employee share is deducted before tax')->inline(false)
                            ->helperText('Turn on only if the school\'s retirement plan qualifies.'),
                    ]),
                    View::make('payroll::setup-peraa-members')->viewData(fn () => ['members' => $this->peraaMembers()]),
                ], 'Private Education Retirement Annuity Association (Employees\' Trust plan): premiums on the basic monthly salary of employees with a PERAA no. (set it in HR > Employees), deducted with the government contributions and remitted on the PERAA Premium Remittance List (Remittance Reports). PERAA loan amortization is a deduction under Pay Items.'),
                $this->tab('tax', 'Withholding tax', [
                    Repeater::make('brackets')->label('Semi-monthly tax table')->addActionLabel('Add bracket')->columns(3)->reorderable(false)
                        ->schema([
                            TextInput::make('over')->label('Taxable pay over')->numeric()->required()->prefix('₱'),
                            TextInput::make('base')->label('Fixed tax')->numeric()->required()->prefix('₱'),
                            TextInput::make('rate')->label('Plus % of the excess')->numeric()->required()->suffix('%')->minValue(0)->maxValue(100),
                        ]),
                ], 'Tax of a cut-off = fixed tax + % of the taxable pay over the bracket\'s amount. Taxable pay is gross pay less non-taxable allowances and the employee\'s contributions.'),
                $this->tab('general', 'General', [
                    Grid::make(4)->schema([
                        Select::make('contributions_on')->label('Deduct contributions on')->required()->selectablePlaceholder(false)
                            ->options(['second' => '2nd cut-off (whole month)', 'split' => 'Half on each cut-off']),
                        $money('contributions_min_compensation', 'No contributions below monthly pay of'),
                        TextInput::make('working_days_per_year')->label('Working days per year')->numeric()->required()->helperText('Daily rate = monthly x 12 / this.'),
                        TextInput::make('hours_per_day')->label('Hours per day')->numeric()->required(),
                        $money('thirteenth_month_exempt', 'Tax-exempt 13th month pay and benefits (a year)'),
                        TextInput::make('overtime_rate')->label('Overtime rate (of the hourly rate)')->numeric()->required()->suffix('%')
                            ->minValue(100)->maxValue(500)->helperText('Overtime pay = hours x hourly rate x this.'),
                        $percent('consultant_thirteenth_month_tax', 'Consultants\' 13th month tax')
                            ->helperText('Flat rate of a consultant\'s whole 13th month pay (no exemption).'),
                    ]),
                ], 'How payroll applies the tables: when contributions are deducted, how daily and hourly rates are worked out from the monthly salary, the yearly tax exemption of the 13th month pay, the overtime rate, and the flat tax on consultants\' 13th month pay.'),
                $this->tab('loans', 'Loan cap', [
                    Grid::make(4)->schema([
                        Toggle::make('enabled')->label('Check loans against the cap')->inline(false),
                        $percent('min_net_rate', 'Net pay must stay at least (of monthly salary)')->columnSpan(2),
                    ]),
                ], 'Checked when a loan is added in Pay Items or its amount per cut-off is raised: the employee\'s net pay a month after all deductions, the new loan included, must stay at least this part of the monthly salary, or the loan is refused. Net pay comes from the latest month of payroll (the monthly salary if none yet).'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedSchema::make('form')]);
    }

    /** @param  array<int, mixed>  $fields */
    private function tab(string $kind, string $label, array $fields, string $help): Tab
    {
        return Tab::make($label)->schema([
            View::make('payroll::setup-history')->viewData(fn () => [
                'kind' => $kind,
                'versions' => app(PayrollRateService::class)->versions($kind),
                'current' => app(PayrollRateService::class)->current($kind),
                'canChange' => self::canChange(),
            ]),
            Section::make('New rates')->description($help)->statePath($kind)->schema([
                ...$fields,
                Grid::make(3)->schema([
                    DatePicker::make('effective_from')->label('Effective from')->required(),
                    TextInput::make('remarks')->maxLength(255)->placeholder('e.g. SSS Circular 2024-006')->columnSpan(2),
                ]),
                Actions::make([
                    Action::make("save_{$kind}")->label('Save new rates')->icon(Heroicon::OutlinedCheck)
                        ->visible(fn () => self::canChange())
                        ->requiresConfirmation()
                        ->modalDescription(fn () => $kind === 'loans'
                            ? 'Loans added from '.($this->data[$kind]['effective_from'] ?? 'that date').' on are checked against this cap.'
                            : 'Payroll for periods from '.($this->data[$kind]['effective_from'] ?? 'that date').' on will use these rates (recompute draft payrolls of those periods).')
                        ->action(fn () => $this->saveKind($kind)),
                ]),
            ]),
            ...($kind === 'sss' ? [View::make('payroll::setup-sss-table')->viewData(fn () => ['rows' => PayrollRateService::sssTable(app(PayrollRateService::class)->get('sss'))])] : []),
        ]);
    }

    /** @return Collection<int, Employee> not separated, with a PERAA no. */
    private function peraaMembers(): Collection
    {
        return Employee::query()->whereNull('date_separated')->orderBy('last_name')->orderBy('first_name')->get()
            ->filter(fn (Employee $e) => filled($e->peraa_no))->values();
    }

    public function saveKind(string $kind): void
    {
        abort_unless(self::canChange(), 403);
        $state = $this->data[$kind] ?? [];
        foreach (self::PERCENTS[$kind] ?? [] as $key) {
            $state[$key] = is_numeric($state[$key] ?? null) ? (float) $state[$key] / 100 : null;
        }
        if ($kind === 'tax') {
            $state['brackets'] = array_values(array_map(fn ($b) => [...$b, 'rate' => is_numeric($b['rate'] ?? null) ? (float) $b['rate'] / 100 : null], $state['brackets'] ?? []));
        }
        try {
            $rate = app(PayrollRateService::class)->save($kind, (string) ($state['effective_from'] ?? ''), $state, $state['remarks'] ?? null, auth()->user());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title(PayrollRate::KINDS[$kind].' rates saved')->body('In effect from '.$rate->effective_from->format('M j, Y').'.')->send();
        $this->fillCurrent();
    }

    public function removeVersion(int $id): void
    {
        abort_unless(self::canChange(), 403);
        $rate = PayrollRate::query()->findOrFail($id);
        try {
            app(PayrollRateService::class)->delete($rate);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Not removed')->body(collect($e->errors())->flatten()->first())->send();

            return;
        }
        Notification::make()->success()->title('Rates removed')->send();
        $this->fillCurrent();
    }
}
