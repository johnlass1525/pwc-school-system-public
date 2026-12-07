<?php

namespace App\Modules\HR\Filament\Resources\LeaveRequests\Pages;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveInterval;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Services\LeaveService;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Term;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManageLeaveRequests extends ManageRecords
{
    protected static string $resource = LeaveRequestResource::class;

    protected static ?string $title = 'Application';

    /** @var array<string, mixed> */
    public array $application = [];

    public function mount(): void
    {
        parent::mount();

        if (LeaveRequestResource::canCreate()) {
            $employee = auth()->user()?->employee;
            $this->resetApplication($employee?->isEligibleForLeave() ? $employee : null);
        }
    }

    public function content(Schema $schema): Schema
    {
        $records = parent::content($schema)->getComponents();

        return $schema->components([
            Text::make('Probationary employees cannot apply for leave.')
                ->visible(fn (): bool => ! LeaveRequestResource::canCreate()
                    && auth()->user()?->employee?->employment_status === EmploymentStatus::Probationary),
            Form::make([EmbeddedSchema::make('applicationForm')])
                ->livewireSubmitHandler('fileApplication')
                ->visible(fn (): bool => LeaveRequestResource::canCreate())
                ->footer([
                    Actions::make([
                        Action::make('fileLeave')->label('File Leave')->submit('fileApplication'),
                        Action::make('clearApplication')->label('Clear')->color('gray')
                            ->action(fn () => $this->resetApplication($this->applicant())),
                    ]),
                ]),
            ...$records,
        ]);
    }

    public function applicationForm(Schema $schema): Schema
    {
        $canFileForOthers = (bool) auth()->user()?->can('hr.manage');

        return $schema->statePath('application')->components([
            Section::make('Employee details')->columns(2)
                ->schema([
                    EmployeeResource::employeePicker('employee_id', modifyQueryUsing: fn (Builder $query): Builder => $query
                        ->whereIn('employment_status', EmploymentStatus::eligibleForLeave()))
                        ->label('Employee ID or name')
                        ->visible($canFileForOthers)->required($canFileForOthers)
                        ->rule(Rule::exists(Employee::class, 'id')->withoutTrashed()->whereIn('employment_status', EmploymentStatus::eligibleForLeave()))
                        ->validationMessages(['exists' => 'Choose an active employee with non-probationary tenure.'])
                        ->afterStateUpdated(function (): void {
                            $this->application = [
                                ...$this->application,
                                ...$this->employeeContact($this->applicant()),
                                'leave_type_id' => null,
                            ];
                        }),
                    TextEntry::make('school_term')->label('School year / semester')
                        ->state(fn (): ?string => $this->academicPeriod())->placeholder('—'),
                    Group::make(fn (): array => ($employee = $this->applicant()) ? LeaveRequestResource::employeeProfile($employee, showPhoto: true) : [])
                        ->columnSpanFull(),
                ]),
            Section::make('Available Leave')->columns(['default' => 1, 'md' => 3])
                ->extraAttributes(['class' => 'pwc-leave-balances'])
                ->schema([
                    Toggle::make('show_all_credits')->label('Show all leave balances')
                        ->live()->visible(fn (): bool => $this->applicant() !== null)->columnSpanFull(),
                    RepeatableEntry::make('available_leave')->hiddenLabel()->state(fn (): array => $this->availableLeave())
                        ->visible(fn (): bool => $this->applicant() !== null)->columnSpan(['default' => 1, 'md' => 2])
                        ->table([TableColumn::make('Leave type'), TableColumn::make('Available days')])
                        ->schema([TextEntry::make('type'), TextEntry::make('available')->weight('bold')]),
                    LeaveRequestResource::leaveTypeField(fn (): ?Employee => $this->applicant()),
                ]),
            Section::make('Dates of leave')->columns(2)
                ->extraAttributes(['class' => 'pwc-leave-dates'])
                ->schema([
                    TextEntry::make('date_filed')->label('Date filed')->state(fn (): string => today()->toDateString())->date()->columnSpanFull(),
                    ...LeaveRequestResource::dateFields(),
                ]),
            Section::make('Contact info while on leave')->columns(2)
                ->schema([
                    Textarea::make('leave_address')->label('Address')->rows(2)->maxLength(255)->columnSpanFull(),
                    TextInput::make('leave_phone')->label('Telephone')->tel()->maxLength(30),
                    TextInput::make('leave_mobile')->label('Mobile')->tel()->maxLength(30),
                ]),
        ]);
    }

    public function fileApplication(): void
    {
        abort_unless(LeaveRequestResource::canAccess() && LeaveRequestResource::canCreate(), 403);
        $data = $this->applicationForm->getState();
        $employee = $this->applicant();
        abort_unless($employee !== null, 404);

        try {
            app(LeaveService::class)->file(
                $employee,
                LeaveType::query()->findOrFail($data['leave_type_id']),
                $data['starts_on'],
                $data['ends_on'],
                (bool) ($data['half_day'] ?? false),
                $data['reason'] ?? null,
                auth()->user(),
                contact: Arr::only($data, ['leave_address', 'leave_phone', 'leave_mobile']),
            );
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(Arr::prependKeysWith($exception->errors(), 'application.'));
        }

        $this->resetApplication($employee);
        $this->activeTab = 'pending';
        $this->resetTable();
        Notification::make()->success()->title('Leave filed for approval')->send();
    }

    private function applicant(): ?Employee
    {
        if (! auth()->user()?->can('hr.manage')) {
            return auth()->user()?->employee;
        }

        $id = filter_var($this->application['employee_id'] ?? null, FILTER_VALIDATE_INT);

        return $id ? Employee::query()->with(['position', 'department'])->find($id) : null;
    }

    private function resetApplication(?Employee $employee): void
    {
        $this->applicationForm->fill([
            'employee_id' => $employee?->id,
            'starts_on' => today()->toDateString(),
            'ends_on' => today()->toDateString(),
            'half_day' => false,
            'show_all_credits' => false,
            ...$this->employeeContact($employee),
        ]);
    }

    private function employeeContact(?Employee $employee): array
    {
        return ['leave_address' => $employee?->address, 'leave_phone' => $employee?->contact_no, 'leave_mobile' => null];
    }

    private function academicPeriod(): ?string
    {
        $date = $this->leaveDate()->toDateString();
        $term = Term::query()->whereIn('type', [TermType::FirstSemester, TermType::SecondSemester, TermType::Summer])
            ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->latest('starts_on')->first();

        return $term?->name ?? SchoolYear::query()->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)
            ->latest('starts_on')->value('name');
    }

    private function leaveDate(): Carbon
    {
        $date = $this->application['starts_on'] ?? null;

        return is_string($date) && Carbon::canBeCreatedFromFormat($date, 'Y-m-d') ? Carbon::parse($date) : today();
    }

    private function availableLeave(): array
    {
        $employee = $this->applicant();
        $showAll = (bool) ($this->application['show_all_credits'] ?? false);
        $balances = $employee ? EmployeeResource::leaveBalances($employee, LeaveInterval::yearFor($this->leaveDate())) : [];

        return array_values(array_filter($balances, fn (array $balance): bool => $showAll
            || $balance['available'] === 'No limit' || (float) $balance['available'] > 0));
    }

    public function getTabs(): array
    {
        return [
            'pending' => Tab::make('Pending')->modifyQueryUsing(fn (Builder $query) => $query->where('status', LeaveStatus::Pending)),
            'approved' => Tab::make('Approved')->modifyQueryUsing(fn (Builder $query) => $query->where('status', LeaveStatus::Approved)),
            'all' => Tab::make('All'),
        ];
    }
}
