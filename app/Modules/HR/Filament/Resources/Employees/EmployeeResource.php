<?php

namespace App\Modules\HR\Filament\Resources\Employees;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Models\User;
use App\Modules\HR\Enums\CivilStatus;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Models\Position;
use App\Modules\HR\Services\LeaveService;
use App\Modules\Students\Enums\Sex;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/** Employee 201 file. */
class EmployeeResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'HR';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'full_name';

    public static function canSeeSensitive(?Model $record = null): bool
    {
        return (bool) auth()->user()?->can('hr.manage');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Personal information')
                    ->columnSpan(2)
                    ->columns(4)
                    ->schema([
                        TextInput::make('last_name')->required()->maxLength(100)->columnSpan(2),
                        TextInput::make('first_name')->required()->maxLength(100)->columnSpan(2),
                        TextInput::make('middle_name')->maxLength(100)->columnSpan(2),
                        TextInput::make('suffix')->maxLength(10),
                        Select::make('sex')->options(Sex::class)->required(),
                        DatePicker::make('birthdate')->maxDate(now())->columnSpan(2),
                        Select::make('civil_status')->options(CivilStatus::class)->columnSpan(2),
                    ]),

                Section::make('Photo')
                    ->columnSpan(1)
                    ->schema([
                        FileUpload::make('photo_path')->hiddenLabel()->image()->avatar()
                            ->disk('public')->directory('employee-photos')->maxSize(2048),
                    ]),

                Section::make('Contact')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('address')->maxLength(255)->columnSpanFull(),
                        TextInput::make('contact_no')->label('Contact no.')->tel()->maxLength(30),
                        TextInput::make('email')->email()->maxLength(255),
                        TextInput::make('emergency_contact_name')->label('Emergency contact')->maxLength(255),
                        TextInput::make('emergency_contact_no')->label('Emergency contact no.')->tel()->maxLength(30),
                    ]),

                Section::make('Job')
                    ->columnSpan(1)
                    ->schema([
                        TextInput::make('employee_no')->label('Employee no.')->disabled()->dehydrated(false)->placeholder('Issued on save'),
                        Select::make('department_id')->label('Department')
                            ->options(fn () => Department::query()->orderBy('name')->pluck('name', 'id')),
                        Select::make('position_id')->label('Position')
                            ->options(fn () => Position::query()->orderBy('title')->pluck('title', 'id'))
                            ->hiddenOn('create')
                            ->helperText('Changes with a new contract.')
                            ->disabled(),
                        DatePicker::make('date_hired')->required()->default(now()),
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

                Section::make('Government IDs and bank')
                    ->description('Stored encrypted. Visible to HR only.')
                    ->columnSpan(2)
                    ->columns(2)
                    ->visible(fn () => self::canSeeSensitive())
                    ->schema([
                        TextInput::make('tin')->label('TIN')->maxLength(20),
                        TextInput::make('sss_no')->label('SSS no.')->maxLength(20),
                        TextInput::make('philhealth_no')->label('PhilHealth no.')->maxLength(20),
                        TextInput::make('pagibig_no')->label('Pag-IBIG MID no.')->maxLength(20),
                        TextInput::make('bank_account_no')->label('Bank account no. (payroll)')->maxLength(30),
                    ]),

                // First contract, only when hiring. Later changes go through Contracts.
                Section::make('First contract')
                    ->columnSpanFull()
                    ->columns(4)
                    ->visibleOn('create')
                    ->statePath('contract')
                    ->schema([
                        Select::make('position_id')->label('Position')
                            ->options(fn () => Position::query()->orderBy('title')->pluck('title', 'id'))->required(),
                        Select::make('employment_status')->label('Status')
                            ->options(collect(EmploymentStatus::active())->mapWithKeys(fn ($s) => [$s->value => $s->getLabel()]))
                            ->default(EmploymentStatus::Probationary->value)->required(),
                        Select::make('pay_basis')->options(PayBasis::class)->default(PayBasis::Monthly->value)->required()->live(),
                        TextInput::make('rate')
                            ->label(fn (Get $get) => match (PayBasis::tryFrom((string) ($get('pay_basis')?->value ?? $get('pay_basis')))) {
                                PayBasis::Daily => 'Daily rate', PayBasis::Hourly => 'Hourly rate', default => 'Monthly rate',
                            })
                            ->numeric()->minValue(0)->prefix('₱')->required(),
                        DatePicker::make('ends_on')->label('Contract ends')->helperText('Leave empty if open-ended.'),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Tabs::make()->tabs([
                    Tab::make('Profile')->columns(4)->schema([
                        ImageEntry::make('photo_path')->hiddenLabel()->disk('public')->circular()->imageSize(110)->placeholder('No photo'),
                        TextEntry::make('employee_no')->label('Employee no.')->weight('bold')->copyable(),
                        TextEntry::make('employment_status')->label('Status')->badge(),
                        TextEntry::make('date_hired')->date('F j, Y'),
                        TextEntry::make('full_name')->label('Name'),
                        TextEntry::make('sex'),
                        TextEntry::make('birthdate')->date('F j, Y')->placeholder('-'),
                        TextEntry::make('civil_status')->placeholder('-'),
                        TextEntry::make('contact_no')->label('Contact no.')->placeholder('-'),
                        TextEntry::make('email')->placeholder('-'),
                        TextEntry::make('address')->placeholder('-')->columnSpan(2),
                        TextEntry::make('emergency_contact_name')->label('Emergency contact')->placeholder('-'),
                        TextEntry::make('emergency_contact_no')->label('Emergency contact no.')->placeholder('-'),
                        TextEntry::make('date_separated')->label('Separated')->date('F j, Y')->visible(fn (Employee $record) => $record->date_separated !== null),
                    ]),
                    Tab::make('Job')->columns(4)->schema([
                        TextEntry::make('department.name')->label('Department')->placeholder('-'),
                        TextEntry::make('position.title')->label('Position')->placeholder('-'),
                        TextEntry::make('biometric_id')->label('Time clock ID')->placeholder('-'),
                        TextEntry::make('user.email')->label('Login account')->placeholder('None'),
                        TextEntry::make('currentContract.pay_basis')->label('Pay basis')->placeholder('-')
                            ->visible(fn () => self::canSeeSensitive()),
                        TextEntry::make('currentContract.rate')->label('Current rate')->money('PHP')->placeholder('-')
                            ->visible(fn () => self::canSeeSensitive()),
                        TextEntry::make('currentContract.ends_on')->label('Contract ends')->date('F j, Y')->placeholder('Open-ended'),
                    ]),
                    Tab::make('Government IDs')->columns(3)->visible(fn () => self::canSeeSensitive())->schema([
                        TextEntry::make('tin')->label('TIN')->placeholder('-'),
                        TextEntry::make('sss_no')->label('SSS no.')->placeholder('-'),
                        TextEntry::make('philhealth_no')->label('PhilHealth no.')->placeholder('-'),
                        TextEntry::make('pagibig_no')->label('Pag-IBIG MID no.')->placeholder('-'),
                        TextEntry::make('bank_account_no')->label('Bank account no.')->placeholder('-'),
                    ]),
                    Tab::make('Leave balances')->schema([
                        RepeatableEntry::make('leave_balances')
                            ->hiddenLabel()
                            ->state(fn (Employee $record) => self::leaveBalances($record))
                            ->table([
                                TableColumn::make('Leave type'),
                                TableColumn::make('Credits '.now()->year),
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
        $year ??= now()->year;
        $service = app(LeaveService::class);
        $fmt = fn (?float $v) => $v === null ? 'No limit' : rtrim(rtrim(number_format($v, 2), '0'), '.');

        return LeaveType::query()->orderBy('code')->get()->map(function (LeaveType $type) use ($service, $employee, $year, $fmt) {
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
                TextColumn::make('employee_no')->label('Employee no.')->searchable()->sortable(),
                TextColumn::make('last_name')->label('Name')
                    ->formatStateUsing(fn (Employee $record) => $record->full_name)
                    ->searchable(['last_name', 'first_name', 'middle_name'])
                    ->sortable(['last_name', 'first_name']),
                TextColumn::make('position.title')->label('Position')->placeholder('-'),
                TextColumn::make('department.name')->label('Department')->placeholder('-'),
                TextColumn::make('employment_status')->label('Status')->badge(),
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
