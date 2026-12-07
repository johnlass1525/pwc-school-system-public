<?php

namespace App\Modules\HR\Filament\Resources\LeaveRequests\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveCredit;
use App\Modules\HR\Models\LeaveInterval;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Services\LeaveService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Validation\Rule;

class ManualLeaveUpdate extends Page
{
    protected static string $resource = LeaveRequestResource::class;

    protected static ?string $title = 'Manual Leave Update';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(array $parameters = []): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('hr.manage');
    }

    #[Unexposed]
    public static function authorizeResourceAccess(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(['year' => LeaveInterval::currentYear()]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->livewireSubmitHandler('updateCredits')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Save Leave Update')->submit('updateCredits'),
                        Action::make('cancel')->label('Cancel')->color('gray')->action(fn () => $this->loadCredits()),
                    ]),
                ]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Employee and leave year')->columns(2)
                ->extraAttributes(['class' => 'pwc-leave-lookup'])
                ->schema([
                    EmployeeResource::employeePicker('employee_id')->label('Employee ID or name')->required()
                        ->rule(Rule::exists(Employee::class, 'id')->withoutTrashed())
                        ->afterStateUpdated(fn () => $this->clearCreditSelection()),
                    TextInput::make('year')->label('Leave start year')->integer()->minValue(2000)->maxValue(2100)->required()
                        ->helperText('The leave year starts June 1 and ends the following May 31.')
                        ->live(onBlur: true)->afterStateUpdated(fn () => $this->clearCreditSelection()),
                ]),
            Group::make(fn (): array => ($employee = $this->employee()) ? LeaveRequestResource::employeeProfile($employee) : []),
            Section::make('Leave allocation')->columns(['default' => 1, 'md' => 2])
                ->extraAttributes(['class' => 'pwc-leave-balances'])
                ->schema([
                    Select::make('leave_type_id')->label('Leave type')->required()->live()
                        ->options(fn (): array => $this->leaveTypeOptions())
                        ->disabled(fn (): bool => $this->employeeId() === null || $this->year() === null)
                        ->rule(Rule::exists(LeaveType::class, 'id')->withoutTrashed()->whereNotNull('annual_credits'))
                        ->afterStateUpdated(fn () => $this->loadCredits()),
                    TextInput::make('credits')->label('Applicable leave')->suffix('days')
                        ->numeric()->minValue(0)->maxValue(365)->step(0.01)->required()->live(onBlur: true)
                        ->disabled(fn (): bool => empty($this->data['leave_type_id'])),
                    Group::make(fn (): array => $this->balanceEntries())
                        ->columns(['default' => 1, 'sm' => 3])->columnSpanFull(),
                    Toggle::make('show_zero_credits')->label('Show leave types with zero credits')
                        ->live()->columnSpanFull(),
                ]),
        ]);
    }

    public function updateCredits(): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();

        app(LeaveService::class)->setCredits(
            Employee::query()->findOrFail($data['employee_id']),
            LeaveType::query()->findOrFail($data['leave_type_id']),
            (int) $data['year'],
            ['credits' => $data['credits']],
        );
        $this->loadCredits();
        Notification::make()->success()->title('Leave allocation updated')->send();
    }

    private function clearCreditSelection(): void
    {
        $this->data['leave_type_id'] = null;
        $this->data['credits'] = null;
    }

    private function loadCredits(): void
    {
        $this->data['credits'] = $this->balance()['credits'] ?? null;
    }

    private function employeeId(): ?int
    {
        return filter_var($this->data['employee_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
    }

    private function employee(): ?Employee
    {
        $id = $this->employeeId();

        return $id ? Employee::query()->with(['position', 'department'])->find($id) : null;
    }

    private function year(): ?int
    {
        return filter_var($this->data['year'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]) ?: null;
    }

    private function leaveTypeOptions(): array
    {
        $employee = $this->employee();
        $year = $this->year();
        if ($employee === null || $year === null) {
            return [];
        }

        $overrides = LeaveCredit::query()->where('employee_id', $employee->id)->where('year', $year)->pluck('credits', 'leave_type_id');

        return LeaveType::query()->availableTo($employee)->whereNotNull('annual_credits')->orderBy('name')->get(['id', 'code', 'name', 'annual_credits'])
            ->filter(fn (LeaveType $type): bool => ($this->data['show_zero_credits'] ?? false)
                || (string) $type->id === (string) ($this->data['leave_type_id'] ?? '')
                || (float) ($overrides[$type->id] ?? $type->annual_credits) > 0)
            ->mapWithKeys(fn (LeaveType $type): array => [$type->id => "{$type->name} ({$type->code})"])->all();
    }

    /** @return array{credits: ?float, used: float, pending: float, available: ?float}|null */
    private function balance(): ?array
    {
        $employee = $this->employee();
        $year = $this->year();
        $typeId = filter_var($this->data['leave_type_id'] ?? null, FILTER_VALIDATE_INT);
        $type = $employee && $typeId ? LeaveType::query()->availableTo($employee)->whereNotNull('annual_credits')->find($typeId) : null;

        return $employee && $year && $type ? app(LeaveService::class)->balance($employee, $type, $year) : null;
    }

    private function balanceEntries(): array
    {
        $balance = $this->balance();
        if ($balance === null) {
            return [];
        }

        $draft = $this->data['credits'] ?? $balance['credits'];
        $available = is_numeric($draft) ? round((float) $draft - $balance['used'] - $balance['pending'], 2) : $balance['available'];

        return [
            TextEntry::make('consumed')->state($balance['used'])->numeric(2)->suffix(' days'),
            TextEntry::make('pending')->state($balance['pending'])->numeric(2)->suffix(' days'),
            TextEntry::make('available')->state($available)->numeric(2)->suffix(' days')->weight('bold'),
        ];
    }
}
