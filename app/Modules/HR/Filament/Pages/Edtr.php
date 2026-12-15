<?php

namespace App\Modules\HR\Filament\Pages;

use App\Models\User;
use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\EdtrReport;
use App\Modules\HR\Enums\EdtrScheduleType;
use App\Modules\HR\Filament\Resources\AttendanceLogs\AttendanceLogResource;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\EdtrHoliday;
use App\Modules\HR\Models\EdtrHolidayGroup;
use App\Modules\HR\Models\EdtrSetting;
use App\Modules\HR\Models\EdtrWorkSchedule;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\DtrReportService;
use App\Modules\HR\Services\EdtrService;
use App\Modules\HR\Services\EmployeeDropdownOptions;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class Edtr extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'edtr';

    public const SCREENS = [
        'Working Hours Management' => [
            'regular-hours' => 'Set Regular Working Hours',
            'working-hours' => 'Set Working Hours',
            'rest-days' => 'Manage Rest Days',
            'view-working-hours' => 'View / Delete Working Hours',
        ],
        'DTR Operations' => [
            'cut-off' => 'Set DTR Cut-off Dates',
            'night-differential' => 'Night Differential Parameters',
            'night-restrictions' => 'Night Differential Restrictions',
            'late-ut-messages' => 'Late / Undertime Error Messages',
            'dtr-settings' => 'Set DTR Settings',
            'max-time-difference' => 'Max Time Difference',
            'flexi-settings' => 'Set Flexi DTR Settings',
            'without-grace' => 'Set Without Grace Period',
            'without-overtime' => 'Set Without Overtime',
            'view-ot-cost' => 'Set Allowed to View OT Cost',
            'holidays' => 'Set Holidays',
            'holiday-grouping' => 'Holiday Grouping',
            'copy-holidays' => 'Copy Holidays',
            'max-holiday-hours' => 'Max Holiday Hours',
            'adjust-punches' => 'Adjust Time-in / Time-out',
            'print-dtr' => 'View / Print DTR',
            'holiday-restrictions' => 'Holiday Restrictions',
            'restricted-dates' => 'Employees with DTR Entries on Restricted Dates',
            'update-undertime' => 'Update Undertime Minutes',
            'move-awol' => 'Move AWOL to Late / Undertime',
        ],
    ];

    private const TABLE_SCREENS = [
        'regular-hours', 'working-hours', 'view-working-hours',
        'holidays', 'holiday-grouping', 'holiday-restrictions',
        'restricted-dates', 'update-undertime', 'move-awol',
    ];

    private const POLICY_SETUP = [
        'night-differential', 'night-restrictions', 'max-time-difference', 'flexi-settings',
        'without-overtime', 'view-ot-cost', 'max-holiday-hours',
    ];

    private const WEEKDAYS = [
        1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
        5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
    ];

    #[Locked]
    public string $screen = 'regular-hours';

    /** @var array<string, mixed> */
    public array $data = [];

    /** @var array<string, mixed> */
    #[Locked]
    public array $dtrFilters = [];

    #[Locked]
    public ?int $dtrEmployeeId = null;

    #[Locked]
    public ?EdtrReport $dtrReportMode = null;

    #[Locked]
    public int $holidayYear;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return PageAccess::allows(static::class) && $user?->can('hr.attendance') && $user->can('hr.manage');
    }

    public static function canAccessScreen(string $screen): bool
    {
        if ($screen === 'adjust-punches') {
            return AttendanceLogResource::canAccess();
        }

        $user = auth()->user();

        return PageAccess::allowsPage('hr.edtr.'.$screen) && $user?->can('hr.attendance') && $user->can('hr.manage');
    }

    public static function getNavigationItems(): array
    {
        $items = [];

        foreach (self::SCREENS as $group => $screens) {
            $children = [];
            foreach ($screens as $screen => $label) {
                if (! self::canAccessScreen($screen)) {
                    continue;
                }

                $children[] = NavigationItem::make($label)
                    ->url($screen === 'adjust-punches' ? AttendanceLogResource::getUrl('index') : self::getUrl(['screen' => $screen]))
                    ->isActiveWhen(fn (): bool => original_request()->routeIs(self::getRouteName())
                        && original_request()->input('screen', 'regular-hours') === $screen
                        && ($screen !== 'print-dtr' || ! original_request()->has('report')));
            }

            if ($children === []) {
                continue;
            }

            $items[] = NavigationItem::make($group)
                ->group('Edtr')
                ->icon($group === 'Working Hours Management' ? Heroicon::OutlinedCalendarDays : Heroicon::OutlinedClock)
                ->extraAttributes(['data-edtr-section' => true])
                ->childItems($children);
        }

        return $items;
    }

    public function mount(): void
    {
        $screen = request()->query('screen', 'regular-hours');
        if ($screen === 'multiple-hours') {
            abort_unless(self::canAccessScreen('working-hours'), 403);
            $this->redirect(self::getUrl(['screen' => 'working-hours']));

            return;
        }

        abort_unless(is_string($screen) && isset(array_merge(...array_values(self::SCREENS))[$screen]), 404);

        $this->screen = $screen;
        $this->hydrate();

        if ($screen === 'adjust-punches') {
            $this->redirect(AttendanceLogResource::getUrl('index'));

            return;
        }

        if ($screen === 'print-dtr') {
            $selection = request()->query('report');
            $report = is_string($selection) ? EdtrReport::tryFrom($selection) : null;
            abort_if($selection !== null && ! $report?->dtrFormat(), 404);
            $this->dtrReportMode = $report;
            $this->form->fill($this->dtrCutoff() + [
                'monthly' => $this->usesMonthlyDtr(), 'date_mode' => 'cutoff', 'view_type' => 'summary',
                'month' => now()->format('Y-m'), 'exclude_grace' => true, 'employees_per_sheet' => '1',
            ]);
        } elseif ($screen === 'holidays') {
            $this->holidayYear = now()->year;
            $this->form->fill(['holiday_year' => $this->holidayYear]);
        } elseif ($screen === 'working-hours') {
            $this->form->fill();
        } elseif (! in_array($screen, self::TABLE_SCREENS, true)) {
            $defaults = $screen === 'dtr-settings' ? [
                'grace_minutes' => config('hr.schedule.grace_minutes'),
                'show_remarks' => true,
                'time_format' => '12',
            ] : [];
            $this->form->fill(EdtrSetting::valuesFor($screen) + $defaults);
        }
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccessScreen($this->screen), 403);
    }

    public function getTitle(): string
    {
        return $this->dtrReportMode?->label() ?? array_merge(...array_values(self::SCREENS))[$this->screen];
    }

    public function getSubheading(): ?string
    {
        return match ($this->screen) {
            'regular-hours' => 'Set school-wide hours by effective date. An assigned employee schedule takes precedence.',
            'working-hours' => sprintf(
                'Standard hours are %s–%s. A specific-date assignment takes precedence over a recurring schedule.',
                Carbon::createFromTimeString(config('hr.schedule.time_in'))->format('g:i A'),
                Carbon::createFromTimeString(config('hr.schedule.time_out'))->format('g:i A'),
            ),
            'view-working-hours' => 'Review, remove or restore school-wide and employee schedules.',
            'rest-days' => 'Choose school-wide rest days. An assigned employee schedule can override them.',
            'cut-off' => 'These dates are the default period on the daily time record report.',
            'copy-holidays' => 'Copy holidays to the same calendar dates in another year. Existing dates are kept.',
            'holiday-restrictions' => 'Flag holiday dates for follow-up on the restricted-date attendance report.',
            'update-undertime' => 'Record a manual correction and its reason. Biometric imports preserve manual entries.',
            'move-awol' => 'Record a verified absence without leave, then enter late or undertime minutes if it is reclassified.',
            default => in_array($this->screen, self::POLICY_SETUP, true)
                ? 'This page stores policy settings for future attendance and payroll rules.'
                : null,
        };
    }

    public function content(Schema $schema): Schema
    {
        if ($this->screen === 'holidays') {
            return $schema->components([
                Form::make([Section::make('Holiday Maintenance')->schema([EmbeddedSchema::make('form')])])
                    ->id('edtr-holiday-form')
                    ->livewireSubmitHandler('saveHolidayRange')
                    ->footer([Actions::make([
                        Action::make('saveHolidayRange')->label('Save Holiday')->submit('saveHolidayRange')->formId('edtr-holiday-form'),
                    ])]),
                EmbeddedTable::make(),
            ]);
        }

        if ($this->screen === 'print-dtr') {
            return $schema->components([
                Form::make([Section::make('DTR Operations')->schema([EmbeddedSchema::make('form')])])
                    ->id('edtr-dtr-filters')
                    ->livewireSubmitHandler('generateDtr')
                    ->footer([Actions::make([
                        Action::make('generateDtr')->label('Proceed')->submit('generateDtr')->formId('edtr-dtr-filters'),
                    ])]),
                View::make('hr::documents.dtr-results')->viewData(fn (): array => $this->dtrReport())
                    ->visible(fn (): bool => $this->dtrFilters !== []),
            ]);
        }

        if ($this->screen === 'working-hours') {
            return $schema->components([
                Section::make()->schema([EmbeddedSchema::make('form')]),
                EmbeddedTable::make(),
            ]);
        }

        if (in_array($this->screen, self::TABLE_SCREENS, true)) {
            return $schema->components([EmbeddedTable::make()]);
        }

        return $schema->components([Section::make()->schema([EmbeddedSchema::make('form')])]);
    }

    protected function getHeaderActions(): array
    {
        if (in_array($this->screen, self::TABLE_SCREENS, true) || in_array($this->screen, ['adjust-punches', 'print-dtr'], true)) {
            return [];
        }

        return [
            Action::make('apply')->label(match ($this->screen) {
                'copy-holidays' => 'Copy Holidays',
                default => 'Save Settings',
            })->action(fn () => $this->applyForm()),
        ];
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(2)->components(match ($this->screen) {
            'working-hours' => [
                $this->employeePicker('employee_id')->label('Employee ID or name')
                    ->afterStateUpdated(fn () => $this->resetTable()),
                Toggle::make('show_history')->label('Show schedule history')->live()
                    ->afterStateUpdated(fn () => $this->resetTable()),
                Group::make(fn (): array => $this->employeeSummary($this->data['employee_id'] ?? null))
                    ->columns(['default' => 2, 'lg' => 4])->columnSpanFull(),
            ],
            'rest-days' => [
                CheckboxList::make('days')->label('Weekly rest days')->columns(3)->columnSpanFull()->options([
                    1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
                    5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday',
                ]),
            ],
            'cut-off' => [
                DatePicker::make('from')->required(),
                DatePicker::make('through')->required()->afterOrEqual('from'),
            ],
            'print-dtr' => $this->dtrFields(),
            'holidays' => [
                TextInput::make('holiday_year')->label('View holidays for')->integer()->minValue(1900)->maxValue(9999)->required()
                    ->live(onBlur: true)->afterStateUpdated(function (mixed $state): void {
                        $year = filter_var($state, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1900, 'max_range' => 9999]]);
                        if ($year !== false) {
                            $this->holidayYear = $year;
                            $this->resetPage();
                        }
                    }),
                TextInput::make('name')->label('Name of holiday')->trim()->required()->maxLength(255),
                DatePicker::make('holiday_date')->label('From')->rule('date_format:Y-m-d')->minDate('1900-01-01')->maxDate('9999-12-31')->required(),
                DatePicker::make('holiday_through')->label('To')->rule('date_format:Y-m-d')->afterOrEqual('holiday_date')
                    ->maxDate('9999-12-31')
                    ->helperText('Leave blank for a single day.'),
                $this->holidayTypeField(),
                Toggle::make('restrict_dtr')->label('Restricted dates'),
            ],
            'night-differential' => [
                TimePicker::make('starts_at')->seconds(false)->required(),
                TimePicker::make('ends_at')->seconds(false)->required()->different('starts_at'),
                TextInput::make('rate_percent')->label('Differential rate')->numeric()->minValue(0)->maxValue(100)->suffix('%')->required(),
            ],
            'night-restrictions', 'without-grace', 'without-overtime' => [
                $this->employeePicker('employee_ids')->label('Employees')->multiple()->columnSpanFull(),
            ],
            'late-ut-messages' => [
                TextInput::make('missing_in')->label('Missing time-in message')->maxLength(255)->placeholder('Missing time in'),
                TextInput::make('missing_out')->label('Missing time-out message')->maxLength(255)->placeholder('Missing time out'),
            ],
            'dtr-settings' => [
                $this->minutes('grace_minutes')->label('Grace period')->required()->suffix('min'),
                Select::make('time_format')->options(['12' => '12-hour', '24' => '24-hour'])->required(),
                Toggle::make('show_remarks')->label('Show remarks on printed DTR'),
            ],
            'max-time-difference' => [$this->minutes('minutes')->label('Maximum time difference')->required()->suffix('min')],
            'flexi-settings' => [
                Toggle::make('enabled')->label('Flexi DTR enabled')->columnSpanFull(),
                TimePicker::make('earliest_in')->label('Earliest time-in')->seconds(false),
                TimePicker::make('latest_in')->label('Latest time-in')->seconds(false)->afterOrEqual('earliest_in'),
                $this->minutes('required_minutes')->label('Required daily work time')->suffix('min'),
            ],
            'view-ot-cost' => [
                Select::make('user_ids')->label('Allowed accounts')->multiple()->searchable()->columnSpanFull()
                    ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all()),
            ],
            'copy-holidays' => [
                TextInput::make('from_year')->label('Source year')->integer()->minValue(1900)->maxValue(9999)->required(),
                TextInput::make('to_year')->label('Destination year')->integer()->minValue(1900)->maxValue(9999)->required()->different('from_year'),
            ],
            'max-holiday-hours' => [TextInput::make('hours')->label('Maximum holiday hours')->numeric()->minValue(0)->maxValue(24)->required()->suffix('h')],
            default => [],
        });
    }

    private function dtrFields(): array
    {
        $monthly = fn (Get $get): bool => $this->usesMonthlyDtr() || (bool) $get('monthly');
        $standard = fn (Get $get): bool => ! $monthly($get);
        $custom = fn (Get $get): bool => $standard($get) && $get('date_mode') === 'custom';
        $letters = array_combine(range('A', 'Z'), range('A', 'Z'));
        $cutoff = $this->dtrCutoff();

        return [
            Checkbox::make('monthly')->label('Go to other report format')->live()->columnSpanFull()
                ->hidden($this->usesMonthlyDtr())
                ->afterStateUpdated(function (): void {
                    $this->dtrFilters = [];
                    $this->dtrEmployeeId = null;
                }),
            Select::make('view_type')->label('View / Print Type')->options(['summary' => 'Summary', 'detail' => 'Detailed'])
                ->required()->visible($standard),
            Select::make('date_mode')->label('Date')->options(['cutoff' => 'Default cut-off date', 'custom' => 'Custom date range'])
                ->required()->live()->visible($standard)->helperText($cutoff['from'].' to '.$cutoff['through']),
            DatePicker::make('from')->required()->visible($custom),
            DatePicker::make('through')->required()->afterOrEqual('from')->visible($custom),
            TextInput::make('month')->label('Report month')->type('month')->rule('date_format:Y-m')->required()->visible($monthly)
                ->helperText('The report includes every day of the selected month.'),
            Select::make('employees_per_sheet')->label('Employees per printed page')->options(['1' => 'One', '2' => 'Two'])
                ->required()->visible($monthly),
            $this->employeePicker('employee_id', true)->label('Employee ID or name')
                ->required($this->dtrReportMode === EdtrReport::IndividualMonthly)
                ->placeholder($this->dtrReportMode === EdtrReport::IndividualMonthly ? 'Select an employee' : 'All employees'),
            Select::make('employment_type')->label('Employment type')->placeholder('All employment types')->searchable()
                ->options(fn (): array => EmployeeDropdownOptions::choices('employment_type')),
            Select::make('college')->placeholder('All colleges')->searchable()
                ->options(fn (): array => EmployeeDropdownOptions::choices('college')),
            Select::make('department_id')->label('Office / department')->placeholder('All offices')->searchable()
                ->options(fn (): array => Department::withTrashed()->orderBy('name')->pluck('name', 'id')->all()),
            TextInput::make('office_prefix')->label('Office / department starts with')->trim()->maxLength(100)->visible($standard),
            Select::make('team')->placeholder('All teams')->searchable()->options(fn (): array => EmployeeDropdownOptions::choices('team')),
            Select::make('last_from')->label('Last name initial from')->options($letters)->placeholder('Any initial'),
            Select::make('last_through')->label('Last name initial through')->options($letters)->placeholder('Any initial'),
            Group::make([
                Checkbox::make('all_on_one_page')->label('Show all employees on a single screen')->visible($standard),
                Checkbox::make('with_dtr')->label('Show only employees with DTR entries'),
                Checkbox::make('exceptions_only')->label('Show only tardiness and undertime')->visible($standard),
                Checkbox::make('hour_format')->label('Show hours in HH:mm format')->visible($standard),
                Checkbox::make('show_updated')->label('Mark manually updated entries (*)')->visible($standard),
                Checkbox::make('show_weekday')->label('Show weekday'),
                Checkbox::make('exclude_grace')->label('Exclude the grace period from late totals')->visible($monthly),
                Checkbox::make('show_exception_summary')->label('Show late / undertime / AWOL summary')->visible($monthly),
            ])->columns(2)->columnSpanFull(),
        ];
    }

    public function generateDtr(): void
    {
        abort_unless($this->screen === 'print-dtr' && self::canAccessScreen('print-dtr'), 403);
        $filters = $this->form->getState();
        $filters['monthly'] = $this->usesMonthlyDtr() || (bool) ($filters['monthly'] ?? false);
        if (filled($filters['last_from'] ?? null) && filled($filters['last_through'] ?? null) && $filters['last_from'] > $filters['last_through']) {
            throw ValidationException::withMessages(['data.last_through' => 'Choose an initial at or after the starting initial.']);
        }

        if ($filters['monthly']) {
            $month = Carbon::createFromFormat('!Y-m', $filters['month']);
            $period = ['from' => $month->toDateString(), 'through' => $month->endOfMonth()->toDateString()];
        } else {
            $period = $filters['date_mode'] === 'cutoff' ? $this->dtrCutoff() : [];
        }

        $this->dtrFilters = $period + $filters;
        $this->dtrEmployeeId = ! $filters['monthly'] && $filters['view_type'] === 'summary' && filled($filters['employee_id'] ?? null)
            ? (int) $filters['employee_id']
            : null;
        $this->resetPage('dtrPage');
    }

    public function toggleDtrEmployee(int $employeeId): void
    {
        abort_unless($this->screen === 'print-dtr' && self::canAccessScreen('print-dtr'), 403);
        $this->dtrEmployeeId = $this->dtrEmployeeId === $employeeId ? null : $employeeId;
    }

    private function dtrCutoff(): array
    {
        return EdtrSetting::valuesFor('cut-off') + [
            'from' => now()->startOfMonth()->toDateString(),
            'through' => now()->toDateString(),
        ];
    }

    private function usesMonthlyDtr(): bool
    {
        return in_array($this->dtrReportMode, [EdtrReport::IndividualMonthly, EdtrReport::Monthly], true);
    }

    private function dtrReport(): array
    {
        $report = app(DtrReportService::class)->viewData($this->dtrFilters, auth()->user()?->name);
        $selectedEmployeeId = $report['reports']->contains('employee.id', $this->dtrEmployeeId) ? $this->dtrEmployeeId : null;

        return [
            ...$report,
            'selectedEmployeeId' => $selectedEmployeeId,
            'printUrl' => URL::signedRoute('documents.dtr-print', [
                'filters' => $this->dtrFilters,
                'dtrPage' => $report['pagination']?->currentPage(),
                'detail_employee' => $selectedEmployeeId,
            ]),
        ];
    }

    private function applyForm(): void
    {
        abort_unless(self::canAccess(), 403);
        $data = $this->form->getState();
        $message = 'Settings saved';

        switch ($this->screen) {
            case 'copy-holidays':
                $count = app(EdtrService::class)->copyHolidays((int) $data['from_year'], (int) $data['to_year']);
                $message = "{$count} holiday(s) copied";
                break;
            default:
                EdtrSetting::query()->updateOrCreate(['section' => $this->screen], ['values' => $data]);
        }

        Notification::make()->success()->title($message)->send();
    }

    public function table(Table $table): Table
    {
        return match ($this->screen) {
            'regular-hours', 'working-hours', 'view-working-hours' => $this->scheduleTable($table),
            'holidays', 'holiday-restrictions' => $this->holidayTable($table),
            'holiday-grouping' => $table->query(EdtrHolidayGroup::query())->defaultSort('name')
                ->columns([TextColumn::make('name')->searchable()->sortable(), TextColumn::make('holidays_count')->counts('holidays')->label('Holidays')])
                ->headerActions([CreateAction::make()->label('Add Holiday Group')->schema($this->groupFields())])
                ->recordActions([EditAction::make()->schema($this->groupFields())]),
            'restricted-dates', 'update-undertime', 'move-awol' => $this->attendanceTable($table),
            default => $table->query(AttendanceLog::query()->whereRaw('1 = 0')),
        };
    }

    private function scheduleTable(Table $table): Table
    {
        $employeeSchedule = $this->screen === 'working-hours';
        $listing = $this->screen === 'view-working-hours';
        $query = EdtrWorkSchedule::query()->with('employee');
        if ($listing) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        } elseif ($employeeSchedule) {
            $query->whereNotNull('employee_id')
                ->when(filter_var($this->data['employee_id'] ?? null, FILTER_VALIDATE_INT), fn ($query, $id) => $query->where('employee_id', $id))
                ->when(! ($this->data['show_history'] ?? false), fn ($query) => $query
                    ->where(fn ($query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', today()->toDateString())));
        } else {
            $query->whereNull('employee_id');
        }

        return $table->query($query)->defaultSort('starts_on', 'desc')
            ->heading($employeeSchedule ? (($this->data['show_history'] ?? false) ? 'Employee working hours history' : 'Current and upcoming working hours') : null)
            ->columns([
                TextColumn::make('employee.last_name')->label('Employee')->placeholder('School-wide')
                    ->formatStateUsing(fn (EdtrWorkSchedule $record): ?string => $record->employee?->full_name)
                    ->searchable(['first_name', 'last_name', 'employee_no'])->visible($employeeSchedule || $listing),
                TextColumn::make('schedule_applies')->label('Applies to')
                    ->state(fn (EdtrWorkSchedule $record): string => self::WEEKDAYS[$record->weekday] ?? ($record->isSpecificDate() ? 'Specific date' : 'Every day'))
                    ->visible($employeeSchedule || $listing),
                TextColumn::make('starts_on')->label('Effective from')->date()->sortable(),
                TextColumn::make('ends_on')->label('Effective through')->date()->placeholder('Open-ended'),
                TextColumn::make('schedule_type')->label('Schedule type')->visible($employeeSchedule || $listing),
                TextColumn::make('working_hours')->label('Time / Hours')->state(fn (EdtrWorkSchedule $record): string => $this->formatWorkingHours($record)),
                TextColumn::make('lunch_break')->label('Lunch break')
                    ->state(fn (EdtrWorkSchedule $record): ?string => $this->formatTimeRange($record->break_starts_at, $record->break_ends_at))
                    ->placeholder('No break')->visible($employeeSchedule || $listing),
            ])
            ->headerActions(match ($this->screen) {
                'working-hours' => [
                    $this->employeeScheduleAction('employeeWeekdays', 'One Employee — Weekdays'),
                    $this->employeeScheduleAction('employeesWeekdays', 'Multiple Employees — Weekdays', multiple: true),
                    $this->employeeScheduleAction('employeeDate', 'One Employee — Specific Date', specificDate: true),
                    $this->employeeScheduleAction('employeesDate', 'Multiple Employees — Specific Date', multiple: true, specificDate: true),
                ],
                'regular-hours' => [CreateAction::make()->label('Add Schedule')->schema($this->scheduleFields())],
                default => [],
            })
            ->recordActions($listing ? [DeleteAction::make(), RestoreAction::make()] : [
                EditAction::make()
                    ->schema(fn (EdtrWorkSchedule $record): array => [
                        ...($employeeSchedule ? [$this->employeePicker('employee_id')->label('Employee')->required()] : []),
                        ...($record->weekday === null ? [] : [Select::make('weekday')->options(self::WEEKDAYS)->required()]),
                        ...$this->scheduleFields($employeeSchedule && $record->isSpecificDate(), $employeeSchedule),
                    ])
                    ->mutateRecordDataUsing(fn (EdtrWorkSchedule $record, array $data): array => $data + [
                        'no_break' => $record->break_starts_at === null,
                        'required_hours' => $this->requiredHours($record),
                    ])
                    ->mutateDataUsing(function (EdtrWorkSchedule $record, array $data) use ($employeeSchedule): array {
                        if (! $employeeSchedule) {
                            return $data;
                        }

                        return $this->employeeScheduleAttributes($data, $record->isSpecificDate())
                            + array_intersect_key($data, ['employee_id' => true, 'weekday' => true]);
                    }),
                ...($employeeSchedule ? [$this->closeScheduleAction(), DeleteAction::make()] : []),
            ])
            ->filters($listing ? [TrashedFilter::make()] : []);
    }

    private function employeeScheduleAction(string $name, string $label, bool $multiple = false, bool $specificDate = false): Action
    {
        $employeeField = $multiple ? 'employee_ids' : 'employee_id';

        return Action::make($name)->label($label)
            ->modalSubmitActionLabel('Assign Hours')
            ->schema([
                $this->employeePicker($employeeField)->label($multiple ? 'Employees' : 'Employee')
                    ->multiple($multiple)->required()->columnSpanFull()
                    ->default(fn () => $multiple ? [] : ($this->data['employee_id'] ?? null)),
                ...($multiple ? [] : [
                    Group::make(fn (Get $get): array => $this->employeeSummary($get($employeeField)))
                        ->columns(['default' => 2, 'lg' => 4])->columnSpanFull(),
                ]),
                ...$this->scheduleFields($specificDate, employeeSchedule: true),
                ...($specificDate ? [] : [
                    CheckboxList::make('weekdays')->label('Days')->options(self::WEEKDAYS)->default(config('hr.schedule.workdays'))
                        ->required()->columns(['default' => 2, 'md' => 5])->columnSpanFull(),
                    Toggle::make('close_previous')->label('Close previous active working hours')
                        ->helperText('Ends earlier schedules for the selected employees the day before this schedule starts.')
                        ->columnSpanFull(),
                ]),
            ])
            ->action(function (Action $action, array $data) use ($employeeField, $specificDate): void {
                abort_unless(self::canAccess(), 403);
                $employeeIds = array_map('intval', (array) $data[$employeeField]);
                app(EdtrService::class)->assignSchedules(
                    $employeeIds,
                    $this->employeeScheduleAttributes($data, $specificDate),
                    $specificDate ? [null] : array_map('intval', $data['weekdays']),
                    closePrevious: (bool) ($data['close_previous'] ?? false),
                );
                $action->success();
            })->successNotificationTitle('Working hours assigned');
    }

    private function closeScheduleAction(): Action
    {
        return Action::make('closeSchedule')->label('Close')
            ->visible(fn (EdtrWorkSchedule $record): bool => ! $record->isSpecificDate() && ($record->ends_on === null || $record->ends_on->gte(today())))
            ->modalHeading('Close working hours')
            ->modalSubmitActionLabel('Close Schedule')
            ->schema([
                DatePicker::make('ends_on')->label('Last effective date')->required()
                    ->minDate(fn (EdtrWorkSchedule $record) => $record->starts_on)
                    ->maxDate(fn (EdtrWorkSchedule $record) => $record->ends_on)
                    ->default(fn (EdtrWorkSchedule $record) => today()->max($record->starts_on)),
            ])
            ->action(function (Action $action, EdtrWorkSchedule $record, array $data): void {
                abort_unless(self::canAccess(), 403);
                app(EdtrService::class)->closeSchedule($record, $data['ends_on']);
                $action->success();
            })->successNotificationTitle('Working hours closed');
    }

    private function employeeSummary(mixed $key): array
    {
        $id = filter_var($key, FILTER_VALIDATE_INT);
        $employee = $id ? Employee::query()->with(['position', 'department'])->find($id) : null;
        if ($employee === null) {
            return [];
        }

        return [
            TextEntry::make('schedule_employee_name')->label('Employee name')->state($employee->full_name),
            TextEntry::make('schedule_employee_status')->label('Employee status')->state($employee->employment_status?->getLabel())->placeholder('—'),
            TextEntry::make('schedule_employee_position')->label('Position')->state($employee->position?->title)->placeholder('—'),
            TextEntry::make('schedule_employee_office')->label('College / Office')
                ->state(collect([$employee->college, $employee->department?->name])->filter()->unique()->join(' / '))->placeholder('—'),
        ];
    }

    private function formatWorkingHours(EdtrWorkSchedule $record): string
    {
        $range = $this->formatTimeRange($record->time_in, $record->time_out);

        return match ($record->schedule_type) {
            EdtrScheduleType::Regular => 'School-wide hours',
            EdtrScheduleType::NonDtr => '—',
            EdtrScheduleType::Flexible => "{$range} start · {$this->requiredHours($record)} hr",
            default => $range ?? '—',
        };
    }

    private function requiredHours(EdtrWorkSchedule $record): ?string
    {
        return $record->required_minutes === null ? null : rtrim(rtrim(number_format($record->required_minutes / 60, 2, '.', ''), '0'), '.');
    }

    private function formatTimeRange(?string $start, ?string $end): ?string
    {
        if ($start === null || $end === null) {
            return null;
        }

        return Carbon::createFromTimeString($start)->format('g:i A').' – '.Carbon::createFromTimeString($end)->format('g:i A');
    }

    private function holidayTable(Table $table): Table
    {
        $manage = $this->screen === 'holidays';
        $fields = [
            DatePicker::make('holiday_date')->label('Date')->required()->unique(ignoreRecord: true),
            TextInput::make('name')->label('Name of holiday')->trim()->required()->maxLength(255),
            $this->holidayTypeField(),
            Toggle::make('restrict_dtr')->label('Restricted date'),
        ];

        return $table->query(fn () => EdtrHoliday::query()->with('group')->when($manage,
            fn ($query) => $query->withoutGlobalScope(SoftDeletingScope::class)->forYear($this->holidayYear)
        ))
            ->heading($manage ? 'List of Holidays' : null)
            ->defaultSort('holiday_date', $manage ? 'asc' : 'desc')
            ->columns([
                TextColumn::make('name')->label('Holiday')->searchable(),
                TextColumn::make('holiday_date')->label('Date')->date()->sortable(),
                TextColumn::make('group.name')->label($manage ? 'Type of holiday' : 'Group')->placeholder('—'),
                IconColumn::make('restrict_dtr')->label('Restricted date')->boolean(),
            ])
            ->headerActions($manage ? [
                Action::make('printHolidays')->label('Print Holidays')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (): string => route('documents.holidays', ['year' => $this->holidayYear]))->openUrlInNewTab(),
            ] : [])
            ->recordActions($manage
                ? [EditAction::make()->schema($fields), DeleteAction::make(), RestoreAction::make()]
                : [EditAction::make()->label('Set Restriction')->schema([Toggle::make('restrict_dtr')->label('Restricted date')])])
            ->filters($manage ? [TrashedFilter::make()] : []);
    }

    private function holidayTypeField(): Select
    {
        return Select::make('group_id')->label('Type of holiday')->searchable()->exists(EdtrHolidayGroup::class, 'id')
            ->options(fn (): array => EdtrHolidayGroup::query()->orderBy('name')->pluck('name', 'id')->all())
            ->createOptionForm($this->groupFields())
            ->createOptionUsing(fn (array $data): int => EdtrHolidayGroup::query()->create($data)->id)
            ->createOptionModalHeading('Add Holiday Type')
            ->createOptionAction(fn (Action $action): Action => $action->label('Add holiday type'));
    }

    public function saveHolidayRange(): void
    {
        abort_unless($this->screen === 'holidays' && self::canAccessScreen('holidays'), 403);
        $data = $this->form->getState();
        $from = Carbon::parse($data['holiday_date']);
        $through = Carbon::parse($data['holiday_through'] ?? $data['holiday_date']);

        try {
            $count = app(EdtrService::class)->addHolidayRange($from, $through, [
                'name' => $data['name'],
                'group_id' => isset($data['group_id']) ? (int) $data['group_id'] : null,
                'restrict_dtr' => (bool) ($data['restrict_dtr'] ?? false),
            ]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['data.holiday_date' => $exception->errors()['holiday_date']]);
        }

        $year = (int) $data['holiday_year'];
        $this->holidayYear = $year >= $from->year && $year <= $through->year ? $year : $from->year;
        $this->form->fill(['holiday_year' => $this->holidayYear]);
        $this->resetPage();

        Notification::make()->success()->title(trans_choice('{1} :count holiday date saved|[2,*] :count holiday dates saved', $count))->send();
    }

    private function attendanceTable(Table $table): Table
    {
        $query = AttendanceLog::query()->with('employee');
        $actions = [];
        $header = [];

        if ($this->screen === 'restricted-dates') {
            $query->whereIn(DB::raw('date(work_date)'), EdtrHoliday::query()->where('restrict_dtr', true)->select('holiday_date'));
        } elseif ($this->screen === 'update-undertime') {
            $query->where(fn ($query) => $query->whereNull('exception_status')->orWhere('exception_status', 'adjusted'));
            $actions[] = Action::make('updateUndertime')->label('Update Undertime')
                ->fillForm(fn (AttendanceLog $record): array => $record->only('minutes_undertime'))
                ->schema([$this->minutes('minutes_undertime')->required(), $this->reason()])
                ->action(function (AttendanceLog $record, array $data): void {
                    abort_unless(self::canAccess(), 403);
                    $record->update(['minutes_undertime' => $data['minutes_undertime'], 'source' => 'manual', 'remarks' => $data['reason']]);
                })->successNotificationTitle('Undertime updated');
        } else {
            $query->where('exception_status', 'awol');
            $header[] = Action::make('recordAwol')->label('Record AWOL')
                ->schema([$this->employeePicker('employee_id')->required(), DatePicker::make('work_date')->required()->maxDate(now()), $this->reason()])
                ->action(function (array $data): void {
                    abort_unless(self::canAccess(), 403);
                    app(EdtrService::class)->recordAwol((int) $data['employee_id'], $data['work_date'], $data['reason']);
                })->successNotificationTitle('AWOL recorded');
            $actions[] = Action::make('classifyAwol')->label('Reclassify')
                ->schema([$this->minutes('minutes_late')->required()->default(0), $this->minutes('minutes_undertime')->required()->default(0), $this->reason()])
                ->action(function (AttendanceLog $record, array $data): void {
                    abort_unless(self::canAccess(), 403);
                    app(EdtrService::class)->classifyAwol($record, (int) $data['minutes_late'], (int) $data['minutes_undertime'], $data['reason']);
                })->successNotificationTitle('AWOL reclassified');
        }

        return $table->query($query)->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')->label('Date')->date()->sortable(),
                TextColumn::make('employee.last_name')->label('Employee')
                    ->formatStateUsing(fn (AttendanceLog $record): string => $record->employee->full_name)
                    ->searchable(['first_name', 'last_name', 'employee_no']),
                TextColumn::make('time_in')->time('g:i A')->placeholder('—'),
                TextColumn::make('time_out')->time('g:i A')->placeholder('—'),
                TextColumn::make('minutes_late')->label('Late (min)'),
                TextColumn::make('minutes_undertime')->label('Undertime (min)'),
                TextColumn::make('remarks')->wrap(),
            ])->headerActions($header)->recordActions($actions);
    }

    private function scheduleFields(bool $specificDate = false, bool $employeeSchedule = false): array
    {
        $usesTimeFields = fn (Get $get): bool => ! $employeeSchedule || in_array(
            $get('schedule_type'), [EdtrScheduleType::Fixed, EdtrScheduleType::Flexible], true,
        );
        $isFlexible = fn (Get $get): bool => $get('schedule_type') === EdtrScheduleType::Flexible;
        $hasBreak = fn (Get $get): bool => $get('schedule_type') !== EdtrScheduleType::NonDtr && ! $get('no_break');

        return [
            ...($employeeSchedule ? [
                Radio::make('schedule_type')->label('Working hours')->options(EdtrScheduleType::class)
                    ->default(EdtrScheduleType::Fixed->value)->inline()->required()->live()->columnSpanFull(),
            ] : []),
            TimePicker::make('time_in')->label(fn (Get $get): string => $isFlexible($get) ? 'Earliest valid time-in' : 'Time in')
                ->seconds(false)->required()->visible($usesTimeFields)->default(config('hr.schedule.time_in')),
            TimePicker::make('time_out')->label(fn (Get $get): string => $isFlexible($get) ? 'Latest valid time-in' : 'Time out')
                ->seconds(false)->required()->visible($usesTimeFields)->after('time_in')->default(config('hr.schedule.time_out')),
            ...($employeeSchedule ? [
                Toggle::make('no_break')->label('Employee has no break time')->default(true)->live()->columnSpanFull()
                    ->visible(fn (Get $get): bool => $get('schedule_type') !== EdtrScheduleType::NonDtr),
                TimePicker::make('break_starts_at')->label('Fixed lunch break starts')->seconds(false)
                    ->required()->visible($hasBreak)->default('12:00'),
                TimePicker::make('break_ends_at')->label('Fixed lunch break ends')->seconds(false)
                    ->required()->visible($hasBreak)->after('break_starts_at')->default('13:00'),
                TextInput::make('required_hours')->label('Number of hours')->numeric()->step(0.01)
                    ->minValue(0.01)->maxValue(24)->suffix('hours')->helperText('Working hours excluding lunch.')
                    ->required()->visible($isFlexible)->columnSpanFull(),
            ] : []),
            DatePicker::make('starts_on')->label($specificDate ? 'Work date' : 'Effective from')->required()->default(now()),
            ...($specificDate ? [] : [DatePicker::make('ends_on')->label('Effective through')->afterOrEqual('starts_on')]),
        ];
    }

    private function employeeScheduleAttributes(array $data, bool $specificDate): array
    {
        $type = $data['schedule_type'];
        $usesTimeFields = in_array($type, [EdtrScheduleType::Fixed, EdtrScheduleType::Flexible], true);
        $hasBreak = $type !== EdtrScheduleType::NonDtr && ! $data['no_break'];

        return [
            'schedule_type' => $type->value,
            'starts_on' => $data['starts_on'],
            'ends_on' => $specificDate ? $data['starts_on'] : $data['ends_on'],
            'time_in' => $usesTimeFields ? $data['time_in'] : null,
            'time_out' => $usesTimeFields ? $data['time_out'] : null,
            'break_starts_at' => $hasBreak ? $data['break_starts_at'] : null,
            'break_ends_at' => $hasBreak ? $data['break_ends_at'] : null,
            'required_minutes' => $type === EdtrScheduleType::Flexible ? (int) round($data['required_hours'] * 60) : null,
        ];
    }

    private function groupFields(): array
    {
        return [TextInput::make('name')->label('Group name')->required()->maxLength(255)->unique(ignoreRecord: true)];
    }

    private function employeePicker(string $field, bool $includeArchived = false): Select
    {
        return EmployeeResource::employeePicker($field, $includeArchived)
            ->rule(fn (Select $component) => $component->isMultiple() ? 'array' : Rule::exists(Employee::class, 'id')
                ->when(! $includeArchived, fn ($rule) => $rule->withoutTrashed()))
            ->getOptionLabelsUsing(fn (array $values): array => Employee::withTrashed($includeArchived)->whereKey($values)->get()
                ->mapWithKeys(fn (Employee $employee): array => [$employee->id => "{$employee->employee_no} – {$employee->full_name}"])->all());
    }

    private function minutes(string $field): TextInput
    {
        return TextInput::make($field)->integer()->minValue(0)->maxValue(1440);
    }

    private function reason(): TextInput
    {
        return TextInput::make('reason')->required()->maxLength(255);
    }
}
