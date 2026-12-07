<?php

namespace App\Modules\HR\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\Pages\ManualLeaveUpdate;
use App\Modules\HR\Filament\Resources\LeaveTypes\LeaveTypeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveInterval;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Services\LeaveService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

use function Filament\Support\original_request;

class LeaveWorkflows extends Page
{
    protected static ?string $slug = 'leave';

    private const TITLES = [
        'summary' => 'Leave Summary',
        'apply-credit' => 'Apply Leave Credit',
        'start-interval' => 'Start of Leave Interval',
    ];

    #[Locked]
    public string $screen = 'summary';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return LeaveRequestResource::canAccess() || LeaveTypeResource::canAccess() || ManualLeaveUpdate::canAccess()
            || self::canAccessScreen('summary') || self::canAccessScreen('apply-credit') || self::canAccessScreen('start-interval');
    }

    private static function canAccessScreen(string $screen): bool
    {
        return match ($screen) {
            'summary' => PageAccess::allowsPage('hr.leave_summary') && LeaveRequestResource::canViewAny(),
            'apply-credit' => PageAccess::allowsPage('hr.apply_leave_credit') && (bool) auth()->user()?->can('hr.manage'),
            'start-interval' => PageAccess::allowsPage('hr.start_leave_interval') && (bool) auth()->user()?->can('hr.manage'),
        };
    }

    public static function getNavigationItems(): array
    {
        $children = [];
        if (LeaveTypeResource::canAccess()) {
            $children[] = NavigationItem::make('Leave Setting')->url(LeaveTypeResource::getUrl('index'))
                ->activeWhen(fn (): bool => original_request()->routeIs(LeaveTypeResource::getRouteBaseName().'.*'));
        }
        if (LeaveRequestResource::canAccess()) {
            $children[] = NavigationItem::make('Application')->url(LeaveRequestResource::getUrl('index'))
                ->activeWhen(fn (): bool => original_request()->routeIs(LeaveRequestResource::getRouteBaseName().'.index'));
        }
        if (self::canAccessScreen('summary')) {
            $children[] = self::workflowLink('summary');
        }
        if (ManualLeaveUpdate::canAccess()) {
            $children[] = NavigationItem::make('Manual Leave Update')->url(LeaveRequestResource::getUrl('manual-update'))
                ->activeWhen(fn (): bool => original_request()->routeIs(LeaveRequestResource::getRouteBaseName().'.manual-update'));
        }
        if (self::canAccessScreen('apply-credit')) {
            $children[] = self::workflowLink('apply-credit');
        }
        if (self::canAccessScreen('start-interval')) {
            $children[] = self::workflowLink('start-interval');
        }

        return [
            NavigationItem::make('Leave Application')->group('HR')->sort(20)->icon(Heroicon::OutlinedCalendar)
                ->extraAttributes(['data-leave-section' => true])
                ->badge(LeaveRequestResource::canAccess() ? LeaveRequestResource::getNavigationBadge() : null)
                ->childItems($children),
        ];
    }

    private static function workflowLink(string $screen): NavigationItem
    {
        return NavigationItem::make(self::TITLES[$screen])->url(self::getUrl(['screen' => $screen]))
            ->activeWhen(fn (): bool => original_request()->routeIs(self::getRouteName())
                && original_request()->query('screen', 'summary') === $screen);
    }

    public function mount(): void
    {
        $screen = request()->query('screen', 'summary');
        abort_unless(is_string($screen) && isset(self::TITLES[$screen]), 404);
        $this->screen = $screen;
        $this->hydrate();
        $this->form->fill([
            'year' => LeaveInterval::currentYear(),
            ...($screen === 'summary' ? ['employee_id' => auth()->user()?->employee?->id] : []),
        ]);
    }

    public function hydrate(): void
    {
        abort_unless(self::canAccessScreen($this->screen), 403);
    }

    public function getTitle(): string
    {
        return self::TITLES[$this->screen];
    }

    public function getSubheading(): ?string
    {
        return match ($this->screen) {
            'apply-credit' => 'Set the total annual credits for an employee and leave type.',
            'start-interval' => 'Leave credits reset every June 1. Choose the default period to display until the next reset.',
            default => null,
        };
    }

    public function form(Schema $schema): Schema
    {
        $year = TextInput::make('year')->label('Leave start year')->integer()->minValue(2000)->maxValue(2100)->required()
            ->helperText('Each period runs from June 1 through May 31 of the following year.');
        $employee = Select::make('employee_id')->label('Employee')->searchable()
            ->options(fn (): array => Employee::query()
                ->when($this->screen === 'apply-credit', fn ($query) => $query->active())
                ->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'suffix', 'employee_no'])
                ->mapWithKeys(fn (Employee $record): array => [$record->id => "{$record->employee_no} — {$record->full_name}"])->all());

        return $schema->statePath('data')->columns(2)->components(match ($this->screen) {
            'summary' => [$employee->visible(LeaveRequestResource::seesAll())->live(), $year->live(onBlur: true)],
            'apply-credit' => [
                $employee->required()->live()->afterStateUpdated(fn (Set $set) => $set('leave_type_id', null)),
                Select::make('leave_type_id')->label('Leave type')->required()
                    ->options(fn (): array => ($employee = $this->selectedEmployee())
                        ? LeaveType::query()->availableTo($employee)->whereNotNull('annual_credits')->orderBy('code')->pluck('name', 'id')->all()
                        : [])
                    ->rule(Rule::exists(LeaveType::class, 'id')->withoutTrashed()->whereNotNull('annual_credits')),
                $year,
                TextInput::make('credits')->label('Credits for the year')->numeric()->minValue(0)->maxValue(365)->step(0.01)->required()
                    ->helperText('Replaces the annual credits for this employee and leave type.'),
                TextInput::make('remarks')->maxLength(255)->columnSpanFull(),
            ],
            'start-interval' => [$year],
        });
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([EmbeddedSchema::make('form')]),
            ...($this->screen === 'summary' ? [
                Text::make('Probationary employees cannot use leave.')
                    ->visible(fn (): bool => $this->summaryEmployee()?->employment_status === EmploymentStatus::Probationary),
                Section::make('Leave balances')->visible(fn (): bool => $this->summaryEmployee() !== null)
                    ->schema([
                        RepeatableEntry::make('balances')->hiddenLabel()
                            ->state(fn (): array => $this->summaryBalances())
                            ->table([
                                TableColumn::make('Leave type'), TableColumn::make('Credits'),
                                TableColumn::make('Used'), TableColumn::make('Pending'), TableColumn::make('Available'),
                            ])
                            ->schema([
                                TextEntry::make('type'), TextEntry::make('credits'), TextEntry::make('used'),
                                TextEntry::make('pending'), TextEntry::make('available')->weight('bold'),
                            ]),
                    ]),
            ] : []),
        ]);
    }

    protected function getHeaderActions(): array
    {
        if ($this->screen === 'summary') {
            return [];
        }

        return [
            Action::make('save')->label($this->screen === 'apply-credit' ? 'Apply Leave Credit' : 'Start Leave Interval')
                ->action(fn () => $this->save()),
        ];
    }

    private function summaryEmployee(): ?Employee
    {
        abort_unless(self::canAccessScreen('summary'), 403);
        if (! LeaveRequestResource::seesAll()) {
            return auth()->user()?->employee;
        }

        return $this->selectedEmployee();
    }

    private function selectedEmployee(): ?Employee
    {
        $employeeId = filter_var($this->data['employee_id'] ?? null, FILTER_VALIDATE_INT);

        return $employeeId ? Employee::query()->find($employeeId) : null;
    }

    private function summaryBalances(): array
    {
        $employee = $this->summaryEmployee();
        $year = filter_var($this->data['year'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);

        return $employee && $year ? EmployeeResource::leaveBalances($employee, $year) : [];
    }

    private function save(): void
    {
        abort_unless(in_array($this->screen, ['apply-credit', 'start-interval'], true) && self::canAccessScreen($this->screen), 403);
        $data = $this->form->getState();

        if ($this->screen === 'apply-credit') {
            $employee = Employee::query()->active()->findOrFail($data['employee_id']);
            app(LeaveService::class)->setCredits(
                $employee,
                LeaveType::query()->findOrFail($data['leave_type_id']),
                (int) $data['year'],
                ['credits' => $data['credits'], 'remarks' => $data['remarks'] ?? null],
            );
        } else {
            LeaveInterval::start((int) $data['year']);
        }

        Notification::make()->success()->title($this->screen === 'apply-credit' ? 'Leave credit applied' : 'Leave interval started')->send();
    }
}
