<?php

namespace App\Modules\HR\Filament\Resources\Employees;

use App\Models\User;
use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmployeeDropdownOption;
use App\Modules\HR\Models\LeaveInterval;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\EmployeeDropdownOptions;
use App\Modules\HR\Services\LeaveService;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Livewire\Component;

/** Employee 201 file. */
class EmployeeResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = Employee::class;

    protected static ?string $pluralModelLabel = 'Personal Data';

    protected static bool $shouldRegisterNavigation = false;

    protected static bool $requiresSecurityMaintenanceType = false;

    protected static ?string $recordTitleAttribute = 'full_name';

    public static function canSeeSensitive(?Model $record = null): bool
    {
        return (bool) auth()->user()?->can('hr.manage');
    }

    public static function form(Schema $schema, bool $basicProfile = false): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                ...($basicProfile ? [
                    Section::make()->columnSpanFull()->schema([self::employeeSearch('profile-edit')]),
                ] : []),
                Section::make('Personal information')
                    ->columnSpan(2)
                    ->columns($basicProfile ? 3 : 4)
                    ->schema([
                        ...($basicProfile ? [] : [self::employeeSearch()]),
                        TextInput::make('employee_no')->label('Employee ID')->trim()->maxLength(20)
                            ->unique(ignoreRecord: true)
                            ->live(onBlur: true, condition: fn (string $operation): bool => $operation === 'create')
                            ->required(fn (string $operation): bool => $operation === 'edit')
                            ->helperText(fn (string $operation): ?string => $operation === 'create'
                                ? 'Leave blank to generate from the hiring school year and birth date.'
                                : null)
                            ->columnSpanFull(),
                        ...($basicProfile ? [] : [
                            self::employeeDropdown('salutation', 'Salutation', 30, ['Mr.', 'Ms.', 'Mrs.', 'Mx.', 'Dr.']),
                            TextInput::make('suffix')->maxLength(10),
                        ]),
                        TextInput::make('first_name')->required()->maxLength(100)->columnSpan($basicProfile ? 1 : 2),
                        TextInput::make('middle_name')->maxLength(100)->columnSpan($basicProfile ? 1 : 2),
                        TextInput::make('last_name')->required()->maxLength(100)->columnSpan($basicProfile ? 1 : 2),
                        self::employeeDropdown('sex', 'Gender')->required(),
                        DatePicker::make('birthdate')->label('Birth date')->maxDate(now())->live(onBlur: true)
                            ->required(fn (Get $get, string $operation): bool => $operation === 'create' && blank($get('employee_no')))
                            ->columnSpan(2),
                        TextEntry::make('age')->hidden($basicProfile)->placeholder('-')->state(function (Get $get): ?int {
                            $birthdate = $get('birthdate');

                            return is_string($birthdate) && Carbon::canBeCreatedFromFormat($birthdate, 'Y-m-d')
                                ? Carbon::parse($birthdate)->age
                                : null;
                        }),
                    ]),

                Section::make('Profile photo')
                    ->id('employee-photo')
                    ->columnSpan(1)
                    ->schema([
                        FileUpload::make('photo_path')->hiddenLabel()->image()->avatar()
                            ->disk('public')->directory('employee-photos')->maxSize(2048)
                            ->getUploadedFileUsing(static function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                                $photo = $component->getUploadedFile($file, $storedFileNames);

                                if ($photo !== null) {
                                    $photo['url'] = url('storage', explode('/', $file));
                                }

                                return $photo;
                            }),
                    ]),

                Section::make('Contact details')
                    ->id('contact-info')
                    ->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        TextInput::make('contact_no')->label('Contact numbers')->tel()->maxLength(30),
                        Textarea::make('address')->label($basicProfile ? 'Address' : 'Street address')->maxLength(255)->rows(2)->columnSpanFull(),
                        ...($basicProfile ? [] : [
                            TextInput::make('email')->label('Email address')->email()->maxLength(255),
                            TextInput::make('personnel_details.address.barangay')->label('Barangay')->maxLength(100),
                            TextInput::make('personnel_details.address.city')->label('City / municipality')->maxLength(100),
                            TextInput::make('personnel_details.address.province')->label('State / province')->maxLength(100),
                            TextInput::make('personnel_details.address.country')->label('Country')->maxLength(100),
                            TextInput::make('personnel_details.address.postal_code')->label('Postal code')->maxLength(20),
                            TextInput::make('emergency_contact_name')->label('Emergency contact')->maxLength(255),
                            TextInput::make('personnel_details.emergency.relationship')->label('Emergency contact relationship')->maxLength(100),
                            TextInput::make('emergency_contact_no')->label('Emergency contact mobile / primary phone')->tel()->maxLength(30),
                            TextInput::make('personnel_details.emergency.home_phone')->label('Emergency contact home phone')->tel()->maxLength(30),
                            TextInput::make('personnel_details.emergency.office_phone')->label('Emergency contact office phone')->tel()->maxLength(30),
                            Textarea::make('personnel_details.emergency.address')->label('Emergency contact address')->maxLength(255)->rows(2)->columnSpanFull(),
                        ]),
                    ]),

                Section::make('Current employment record')
                    ->id('current-employment')
                    ->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        ...($basicProfile ? [] : [
                            self::employeeDropdown('employment_category', 'Category', 100),
                            Select::make('security_maintenance_type')->label('Security / Maintenance designation')
                                ->options(SecurityMaintenanceType::class)->enum(SecurityMaintenanceType::class)
                                ->required(static::$requiresSecurityMaintenanceType),
                            self::employeeDropdown('employment_type', 'Employment status'),
                        ]),
                        self::employeeDropdown('college', 'College'),
                        ...($basicProfile ? [] : [self::employeeDropdown('team', 'Team'), self::supervisorPicker($schema)]),
                        Select::make('department_id')->label('Office / department')->searchable()
                            ->options(fn (?Employee $record) => Department::withTrashed()
                                ->where(fn (Builder $query) => $query->whereNull('deleted_at')
                                    ->when($record?->department_id, fn (Builder $query, int $id) => $query->orWhereKey($id)))
                                ->orderBy('name')->pluck('name', 'id'))
                            ->createOptionForm([
                                TextInput::make('code')->required()->maxLength(20)
                                    ->unique(table: Department::class, ignoreRecord: false)->placeholder('BED, COL, ADMIN'),
                                TextInput::make('name')->required()->maxLength(255),
                            ])
                            ->createOptionUsing(fn (array $data): int => Department::query()->create($data)->id)
                            ->createOptionModalHeading('Add office / department')
                            ->createOptionAction(fn (Action $action): Action => self::updateOptionsAction($action)->authorize('create', Department::class)),
                        DatePicker::make('date_hired')->label($basicProfile ? 'Date of employment' : 'Date hired')->required()->default(now()),
                        Select::make('position_id')->label('Position')
                            ->searchable()
                            ->options(fn (?Employee $record) => Position::withTrashed()
                                ->where(fn (Builder $query) => $query->whereNull('deleted_at')
                                    ->when($record?->position_id, fn (Builder $query, int $id) => $query->orWhereKey($id)))
                                ->orderBy('title')->pluck('title', 'id'))
                            ->createOptionForm([
                                TextInput::make('title')->required()->maxLength(255)->placeholder('Teacher I, Registrar, Cashier'),
                                Select::make('department_id')->label('Department')
                                    ->options(fn () => Department::query()->orderBy('name')->pluck('name', 'id')),
                            ])
                            ->createOptionUsing(fn (array $data): int => Position::query()->create($data)->id)
                            ->createOptionModalHeading('Add position')
                            ->createOptionAction(fn (Action $action): Action => self::updateOptionsAction($action)->authorize('create', Position::class)),
                        self::employeeDropdown('employment_status', 'Employment tenure')
                            ->visible(fn (?Employee $record): bool => $record === null || $record->employment_status->isActive())
                            ->default(EmploymentStatus::Probationary->value)->required(),
                        ...($basicProfile ? [
                            DatePicker::make('planned_contract_end')->label('End of contract')->afterOrEqual('date_hired')
                                ->visible(fn (?Employee $record): bool => $record === null || ! $record->contracts()->exists())
                                ->helperText('Optional. Used as the suggested end date when recording the first contract.'),
                            self::currentContractEnd(),
                        ] : [
                            TextEntry::make('separation_status')->label('Separation status')->badge()
                                ->visible(fn (?Employee $record): bool => $record !== null && ! $record->employment_status->isActive())
                                ->state(fn (?Employee $record) => $record?->employment_status),
                            self::currentContractEnd(),
                            TextEntry::make('length_of_service')->visibleOn('edit')->placeholder('-')
                                ->state(fn (?Employee $record) => $record?->length_of_service),
                            TextInput::make('biometric_id')->label('Time clock ID')->maxLength(30)->unique(ignoreRecord: true)
                                ->helperText('The ID enrolled in the biometric device.'),
                            Select::make('user_id')
                                ->label('Login account')
                                ->placeholder('None')
                                ->searchable()
                                ->options(fn (?Employee $record) => User::query()
                                    ->where(fn ($q) => $q->whereDoesntHave('employee')->when($record?->user_id, fn ($q, $id) => $q->orWhere('id', $id)))
                                    ->orderBy('name')->get()->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->username})"]))
                                ->helperText('Lets this employee file their own leave.'),
                        ]),
                    ]),

                ...($basicProfile ? [] : self::additionalPersonalData()),
            ]);
    }

    /** @return list<Section> */
    private static function additionalPersonalData(): array
    {
        return [
            Section::make('Personal data')
                ->columnSpanFull()
                ->columns(4)
                ->schema([
                    self::employeeDropdown('civil_status', 'Civil status'),
                    TextInput::make('place_of_birth')->trim()->maxLength(150),
                    self::employeeDropdown('nationality', 'Nationality', 100),
                    self::employeeDropdown('religion', 'Religion', 100),
                ]),

            Section::make('Government IDs and bank')
                ->description('Stored encrypted. Visible to HR only.')
                ->columnSpanFull()
                ->columns(3)
                ->visible(fn () => self::canSeeSensitive())
                ->schema([
                    TextInput::make('tin')->label('TIN')->maxLength(20),
                    TextInput::make('sss_no')->label('SSS no.')->maxLength(20),
                    TextInput::make('philhealth_no')->label('PhilHealth no.')->maxLength(20),
                    TextInput::make('pagibig_no')->label('Pag-IBIG MID no.')->maxLength(20),
                    TextInput::make('peraa_no')->label('PERAA no.')->maxLength(30),
                    TextInput::make('bank_account_no')->label('Bank account no. (payroll)')->maxLength(30),
                    Toggle::make('no_dtr_deductions')->label('No DTR deductions (payroll)')->columnSpanFull()
                        ->helperText('Full basic pay every cut-off: no late, undertime, absence or leave-without-pay deductions.'),
                    Toggle::make('overtime_pay')->label('Overtime pay (payroll)')->columnSpanFull()
                        ->helperText('Pays the approved overtime entered in Payroll > Overtime.'),
                ]),

            Section::make('Parents')
                ->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextInput::make('father_name')->label("Father's name")->trim()->maxLength(150),
                    TextInput::make('father_occupation')->label("Father's occupation")->trim()->maxLength(150),
                    self::employeeDropdown('father_is_living', "Father's status")->placeholder('Unknown'),
                    TextInput::make('mother_name')->label("Mother's name")->trim()->maxLength(150),
                    TextInput::make('mother_occupation')->label("Mother's occupation")->trim()->maxLength(150),
                    self::employeeDropdown('mother_is_living', "Mother's status")->placeholder('Unknown'),
                ]),

            Section::make('Physical details and remarks')
                ->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextInput::make('height_cm')->label('Height (cm)')->numeric()->minValue(0.01)->maxValue(999.99)->step(0.01)->rule('decimal:0,2'),
                    TextInput::make('weight_lbs')->label('Weight (lb)')->numeric()->minValue(0.01)->maxValue(999.99)->step(0.01)->rule('decimal:0,2'),
                    self::employeeDropdown('blood_type', 'Blood type')->placeholder('Unknown'),
                    Textarea::make('distinguishing_marks')->rows(2)->maxLength(2000)->columnSpanFull(),
                    Textarea::make('remarks')->rows(3)->maxLength(2000)->columnSpanFull(),
                ]),

            Section::make('Skills and languages')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    self::skillsInput('personnel_details.skills'),
                    self::languagesInput('personnel_details.languages'),
                ]),
        ];
    }

    public static function skillsInput(string $field): Repeater
    {
        return Repeater::make($field)->label('Skills')->defaultItems(0)->addActionLabel('Add skill')->columns(2)
            ->schema([
                TextInput::make('name')->label('Skill')->trim()->required()->maxLength(120)->columnSpanFull(),
                TextInput::make('years')->label('Years of use')->numeric()->minValue(0)->step(0.01)->rule('decimal:0,2'),
                TextInput::make('level')->trim()->maxLength(80),
            ]);
    }

    public static function languagesInput(string $field): Repeater
    {
        return Repeater::make($field)->label('Languages')->defaultItems(0)->addActionLabel('Add language')->columns(3)
            ->schema([
                TextInput::make('name')->label('Language')->trim()->required()->maxLength(120)->columnSpanFull(),
                TextInput::make('fluency')->trim()->maxLength(80)->columnSpanFull(),
                Toggle::make('speak'),
                Toggle::make('read'),
                Toggle::make('write'),
            ]);
    }

    private static function employeeDropdown(string $field, string $label, int $maxLength = 150, array $defaults = []): Select
    {
        $baseOptions = EmployeeDropdownOptions::standardOptions($field);
        $fields = [
            TextInput::make('name')->required()->trim()->maxLength($maxLength)
                ->rule(Rule::notIn(array_values($baseOptions)))
                ->unique(table: EmployeeDropdownOption::class, ignoreRecord: false,
                    modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('field', EmployeeDropdownOptions::group($field))),
        ];

        if ($baseOptions !== []) {
            $fields[] = Select::make('value')->label('Corresponding value')->options($baseOptions)->required();
        }

        return Select::make($field)->label($label)->searchable()
            ->options(fn (): array => EmployeeDropdownOptions::choices($field, $defaults))
            ->createOptionForm($fields)
            ->createOptionUsing(fn (array $data): string => EmployeeDropdownOptions::create(
                $field, $data['name'], isset($data['value']) ? (string) $data['value'] : null,
            ))
            ->createOptionModalHeading('Add '.mb_strtolower($label))
            ->createOptionAction(fn (Action $action): Action => self::updateOptionsAction($action)->authorize('hr.manage'));
    }

    private static function updateOptionsAction(Action $action): Action
    {
        return $action->button()->size('xs')->label('Update')->icon(null);
    }

    private static function dropdownLabel(string $field): Closure
    {
        return fn (Employee $record): ?string => EmployeeDropdownOptions::label($record, $field);
    }

    private static function currentContractEnd(): DatePicker
    {
        return DatePicker::make('current_contract_end')->label('End of contract')
            ->visible(fn (?Employee $record): bool => $record?->employment_status->isActive() && $record->currentContract !== null)
            ->helperText('Leave blank for an open-ended contract.');
    }

    private static function employeeSearch(string $editPage = 'edit'): Select
    {
        $scope = static::$requiresSecurityMaintenanceType
            ? fn (Builder $query): Builder => $query->whereNotNull('security_maintenance_type')
            : null;

        return self::employeePicker('employee_search', modifyQueryUsing: $scope)->saved(false)->columnSpanFull()
            ->afterStateUpdated(function (Component $livewire, int|string|null $state) use ($editPage, $scope): void {
                $employee = $state === null ? null : self::findSelectableEmployee($state, modifyQueryUsing: $scope);

                if ($employee !== null) {
                    $livewire->redirect(static::getUrl($editPage, ['record' => $employee]));
                }
            });
    }

    public static function employeePicker(string $field, bool $includeArchived = false, ?Closure $modifyQueryUsing = null, bool $forEditing = true): Select
    {
        return Select::make($field)
            ->label('Search employee')
            ->placeholder('Search by employee ID or name')
            ->searchable()->live()
            ->getSearchResultsUsing(function (string $search) use ($includeArchived, $modifyQueryUsing, $forEditing): array {
                $search = trim(str_replace(',', ' ', $search));
                if ($search === '') {
                    return [];
                }

                $query = Employee::withTrashed($includeArchived)->when($modifyQueryUsing !== null, $modifyQueryUsing);
                self::applyGlobalSearchAttributeConstraints($query, $search);

                return $query->orderBy('last_name')->orderBy('first_name')->limit(20)->get()
                    ->filter(fn (Employee $employee): bool => $forEditing ? self::canEdit($employee) : self::canView($employee))
                    ->mapWithKeys(fn (Employee $employee): array => [$employee->getKey() => self::employeeSearchLabel($employee)])
                    ->all();
            })
            ->getOptionLabelUsing(function (int|string $value) use ($includeArchived, $modifyQueryUsing, $forEditing): ?string {
                $employee = self::findSelectableEmployee($value, $includeArchived, $modifyQueryUsing, $forEditing);

                return $employee === null ? null : self::employeeSearchLabel($employee);
            });
    }

    private static function supervisorPicker(Schema $schema): Select
    {
        return self::employeePicker('supervisor_id', includeArchived: true, modifyQueryUsing: function (Builder $query) use ($schema): Builder {
            $record = $schema->getRecord();
            $employee = $record instanceof Employee ? $record : null;

            return $query->where(fn (Builder $options): Builder => $options->whereNull('deleted_at')->active()
                ->when($employee?->supervisor_id, fn (Builder $options, int $id): Builder => $options->orWhereKey($id)))
                ->when($employee?->id, fn (Builder $options, int $id): Builder => $options->whereKeyNot($id));
        }, forEditing: false)->label('Direct supervisor');
    }

    private static function findSelectableEmployee(int|string $value, bool $includeArchived = false, ?Closure $modifyQueryUsing = null, bool $forEditing = true): ?Employee
    {
        $employee = Employee::withTrashed($includeArchived)->when($modifyQueryUsing !== null, $modifyQueryUsing)->find($value);

        return $employee !== null && ($forEditing ? self::canEdit($employee) : self::canView($employee)) ? $employee : null;
    }

    private static function employeeSearchLabel(Employee $employee): string
    {
        return "{$employee->employee_no} – {$employee->full_name}".($employee->trashed() ? ' (archived)' : '');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Tabs::make()->tabs([
                    Tab::make('Profile')->columns(4)->schema([
                        ImageEntry::make('photo_path')->hiddenLabel()->disk('public')->circular()->imageSize(110)->placeholder('No photo'),
                        TextEntry::make('employee_no')->label('Employee ID')->weight('bold')->copyable(),
                        TextEntry::make('employment_status')->label('Employment tenure')->badge()
                            ->formatStateUsing(self::dropdownLabel('employment_status')),
                        TextEntry::make('date_hired')->date('F j, Y'),
                        TextEntry::make('salutation')->placeholder('-'),
                        TextEntry::make('full_name')->label('Name'),
                        TextEntry::make('sex')->label('Gender')->formatStateUsing(self::dropdownLabel('sex')),
                        TextEntry::make('birthdate')->label('Birth date')->date('F j, Y')->placeholder('-'),
                        TextEntry::make('age')->placeholder('-'),
                        TextEntry::make('length_of_service')->placeholder('-'),
                        TextEntry::make('civil_status')->placeholder('-')->formatStateUsing(self::dropdownLabel('civil_status')),
                        TextEntry::make('contact_no')->label('Contact no.')->placeholder('-'),
                        TextEntry::make('email')->placeholder('-'),
                        TextEntry::make('address')->placeholder('-')->columnSpan(2),
                        TextEntry::make('emergency_contact_name')->label('Emergency contact')->placeholder('-'),
                        TextEntry::make('emergency_contact_no')->label('Emergency contact no.')->placeholder('-'),
                        TextEntry::make('date_separated')->label('Separated')->date('F j, Y')->visible(fn (Employee $record) => $record->date_separated !== null),
                    ]),
                    Tab::make('Job')->columns(4)->schema([
                        TextEntry::make('employment_category')->label('Category')->placeholder('-'),
                        TextEntry::make('security_maintenance_type')->label('Security / Maintenance designation')
                            ->visible(fn (Employee $record): bool => $record->security_maintenance_type !== null),
                        TextEntry::make('employment_type')->label('Employment status')->placeholder('-')
                            ->formatStateUsing(self::dropdownLabel('employment_type')),
                        TextEntry::make('college')->placeholder('-'),
                        TextEntry::make('team')->placeholder('-'),
                        TextEntry::make('supervisor.full_name')->label('Direct supervisor')->placeholder('-'),
                        TextEntry::make('department.name')->label('Office / department')->placeholder('-'),
                        TextEntry::make('position.title')->label('Position')->placeholder('-'),
                        TextEntry::make('biometric_id')->label('Time clock ID')->placeholder('-'),
                        TextEntry::make('user.email')->label('Login account')->placeholder('None'),
                        TextEntry::make('currentContract.pay_basis')->label('Pay basis')->placeholder('-')
                            ->visible(fn () => self::canSeeSensitive()),
                        TextEntry::make('currentContract.rate')->label('Current rate')->money('PHP')->placeholder('-')
                            ->visible(fn () => self::canSeeSensitive()),
                        TextEntry::make('currentContract.ends_on')->label('End of contract')->date('F j, Y')->placeholder('-'),
                    ]),
                    Tab::make('Personal details')->visible(fn () => self::canSeeSensitive())->schema([
                        Section::make('Birth and background')->columns(3)->schema([
                            TextEntry::make('place_of_birth')->placeholder('-'),
                            TextEntry::make('nationality')->placeholder('-'),
                            TextEntry::make('religion')->placeholder('-'),
                        ]),
                        Section::make('Parents')->columns(3)->schema([
                            TextEntry::make('father_name')->label("Father's name")->placeholder('-'),
                            TextEntry::make('father_occupation')->label("Father's occupation")->placeholder('-'),
                            TextEntry::make('father_is_living')->label("Father's status")->placeholder('-')
                                ->formatStateUsing(self::dropdownLabel('father_is_living')),
                            TextEntry::make('mother_name')->label("Mother's name")->placeholder('-'),
                            TextEntry::make('mother_occupation')->label("Mother's occupation")->placeholder('-'),
                            TextEntry::make('mother_is_living')->label("Mother's status")->placeholder('-')
                                ->formatStateUsing(self::dropdownLabel('mother_is_living')),
                        ]),
                        Section::make('Physical details and remarks')->columns(3)->schema([
                            TextEntry::make('height_cm')->label('Height (cm)')->numeric()->placeholder('-'),
                            TextEntry::make('weight_lbs')->label('Weight (lb)')->numeric()->placeholder('-'),
                            TextEntry::make('blood_type')->placeholder('Unknown')->formatStateUsing(self::dropdownLabel('blood_type')),
                            TextEntry::make('distinguishing_marks')->placeholder('-')->columnSpanFull(),
                            TextEntry::make('remarks')->placeholder('-')->columnSpanFull(),
                        ]),
                    ]),
                    Tab::make('Government IDs')->columns(3)->visible(fn () => self::canSeeSensitive())->schema([
                        TextEntry::make('tin')->label('TIN')->placeholder('-'),
                        TextEntry::make('sss_no')->label('SSS no.')->placeholder('-'),
                        TextEntry::make('philhealth_no')->label('PhilHealth no.')->placeholder('-'),
                        TextEntry::make('pagibig_no')->label('Pag-IBIG MID no.')->placeholder('-'),
                        TextEntry::make('peraa_no')->label('PERAA no.')->placeholder('-'),
                        TextEntry::make('bank_account_no')->label('Bank account no.')->placeholder('-'),
                        TextEntry::make('dtr_deductions_setting')->label('DTR deductions (payroll)')
                            ->state(fn (Employee $record) => $record->no_dtr_deductions ? 'None: full basic pay' : 'Deducted'),
                        TextEntry::make('overtime_pay_setting')->label('Overtime pay (payroll)')
                            ->state(fn (Employee $record) => $record->overtime_pay ? 'Paid' : 'Off'),
                    ]),
                    Tab::make('Leave balances')->schema([
                        RepeatableEntry::make('leave_balances')
                            ->hiddenLabel()
                            ->state(fn (Employee $record) => self::leaveBalances($record))
                            ->table([
                                TableColumn::make('Leave type'),
                                TableColumn::make('Credits '.LeaveInterval::label(LeaveInterval::yearFor(today()))),
                                TableColumn::make('Used'),
                                TableColumn::make('Pending'),
                                TableColumn::make('Available'),
                            ])
                            ->schema([
                                TextEntry::make('type'),
                                TextEntry::make('credits'),
                                TextEntry::make('used'),
                                TextEntry::make('pending'),
                                TextEntry::make('available')->weight('bold'),
                            ]),
                    ]),
                ])->persistTabInQueryString(),
            ]);
    }

    /** @return array<int, array<string, string>> */
    public static function leaveBalances(Employee $employee, ?int $year = null): array
    {
        $year ??= LeaveInterval::yearFor(today());
        $service = app(LeaveService::class);
        $fmt = fn (?float $v) => $v === null ? 'No limit' : rtrim(rtrim(number_format($v, 2), '0'), '.');

        return LeaveType::query()->availableTo($employee)->orderBy('code')->get()->map(function (LeaveType $type) use ($service, $employee, $year, $fmt) {
            $b = $service->balance($employee, $type, $year);

            return [
                'type' => "{$type->name} ({$type->code})",
                'credits' => $fmt($b['credits']),
                'used' => $fmt($b['used']),
                'pending' => $fmt($b['pending']),
                'available' => $fmt($b['available']),
            ];
        })->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['department', 'position']))
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('employee_no')->label('Employee ID')->searchable()->sortable(),
                TextColumn::make('last_name')->label('Name')
                    ->formatStateUsing(fn (Employee $record) => $record->full_name)
                    ->searchable(['last_name', 'first_name', 'middle_name'])
                    ->sortable(['last_name', 'first_name']),
                TextColumn::make('position.title')->label('Position')->placeholder('-'),
                TextColumn::make('department.name')->label('Department')->placeholder('-'),
                TextColumn::make('employment_status')->label('Status')->badge()
                    ->formatStateUsing(self::dropdownLabel('employment_status')),
                TextColumn::make('date_hired')->label('Hired')->date()->sortable(),
                TextColumn::make('contact_no')->label('Contact no.')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('employment_status')->label('Status')->options(EmploymentStatus::class)->multiple()
                    ->default(collect(EmploymentStatus::active())->map->value->all()),
                SelectFilter::make('department_id')->label('Department')->relationship('department', 'name'),
                TrashedFilter::make(),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ContractsRelationManager::class,
            RelationManagers\LeaveRequestsRelationManager::class,
            RelationManagers\LeaveCreditsRelationManager::class,
            RelationManagers\AttendanceRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmployees::route('/'),
            'create' => Pages\CreateEmployee::route('/create'),
            'profile' => Pages\CreatePersonnelProfile::route('/new-personnel-profile'),
            'profile-edit' => Pages\EditPersonnelProfile::route('/{record}/edit-personnel-profile'),
            'view' => Pages\ViewEmployee::route('/{record}'),
            'edit' => Pages\EditEmployee::route('/{record}/edit'),
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['employee_no', 'last_name', 'first_name'];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
