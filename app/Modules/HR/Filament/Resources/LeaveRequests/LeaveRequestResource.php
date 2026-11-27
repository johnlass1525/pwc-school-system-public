<?php

namespace App\Modules\HR\Filament\Resources\LeaveRequests;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Services\LeaveService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class LeaveRequestResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = LeaveRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendar;

    protected static string|UnitEnum|null $navigationGroup = 'HR';

    protected static ?int $navigationSort = 20;

    /** HR and approvers see everyone's leave; other staff see only their own. */
    public static function seesAll(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->can('hr.view') || $user?->can('hr.approve_leave'));
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['employee', 'leaveType', 'reviewer']);

        return self::seesAll() ? $query : $query->where('employee_id', auth()->user()?->employee?->id ?? 0);
    }

    public static function getNavigationBadge(): ?string
    {
        if (! auth()->user()?->can('hr.approve_leave')) {
            return null;
        }

        $pending = LeaveRequest::query()->where('status', LeaveStatus::Pending)->count();

        return $pending ? (string) $pending : null;
    }

    public static function form(Schema $schema): Schema
    {
        $canFileForOthers = (bool) auth()->user()?->can('hr.manage');

        return $schema->columns(2)->components([
            Select::make('employee_id')
                ->label('Employee')
                ->visible($canFileForOthers)
                ->required($canFileForOthers)
                ->searchable()
                ->options(fn () => Employee::query()->active()->orderBy('last_name')->get()
                    ->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->full_name} ({$e->employee_no})"]))
                ->live()
                ->columnSpanFull(),
            Select::make('leave_type_id')
                ->label('Leave type')
                ->required()
                ->options(fn () => LeaveType::query()->orderBy('code')->pluck('name', 'id'))
                ->live()
                ->helperText(fn (Get $get) => self::balanceHint($get))
                ->columnSpanFull(),
            DatePicker::make('starts_on')->required()->default(now())->live(),
            DatePicker::make('ends_on')->required()->default(now())->afterOrEqual('starts_on')->live(),
            Toggle::make('half_day')->label('Half day')->inline(false)->live()
                ->helperText(fn (Get $get) => self::daysHint($get)),
            TextInput::make('reason')->maxLength(255),
        ]);
    }

    private static function filingEmployee(Get $get): ?Employee
    {
        return auth()->user()?->can('hr.manage')
            ? ($get('employee_id') ? Employee::find($get('employee_id')) : null)
            : auth()->user()?->employee;
    }

    private static function balanceHint(Get $get): ?string
    {
        $employee = self::filingEmployee($get);
        $type = $get('leave_type_id') ? LeaveType::find($get('leave_type_id')) : null;
        if (! $employee || ! $type) {
            return null;
        }

        $year = $get('starts_on') ? Carbon::parse($get('starts_on'))->year : now()->year;
        $b = app(LeaveService::class)->balance($employee, $type, $year);

        return $b['available'] === null
            ? 'No limit for this leave type.'
            : "Available {$year}: {$b['available']} day(s) (credits {$b['credits']}, used {$b['used']}, pending {$b['pending']}).";
    }

    private static function daysHint(Get $get): ?string
    {
        if (! $get('starts_on') || ! $get('ends_on') || $get('ends_on') < $get('starts_on')) {
            return null;
        }

        $days = app(LeaveService::class)->countDays($get('starts_on'), $get('ends_on'), (bool) $get('half_day'));

        return "Counts as {$days} working day(s).";
    }

    /** Create-action handler: files through LeaveService and shows rule errors as a notification. */
    public static function fileFromForm(array $data, Action $action): ?LeaveRequest
    {
        $employee = auth()->user()->can('hr.manage')
            ? Employee::query()->findOrFail($data['employee_id'])
            : auth()->user()->employee;

        try {
            return app(LeaveService::class)->file(
                $employee,
                LeaveType::query()->findOrFail($data['leave_type_id']),
                $data['starts_on'],
                $data['ends_on'],
                (bool) ($data['half_day'] ?? false),
                $data['reason'] ?? null,
                auth()->user(),
            );
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Leave not filed')->body(collect($e->errors())->flatten()->first())->send();
            $action->halt();

            return null;
        }
    }

    public static function table(Table $table): Table
    {
        $service = fn () => app(LeaveService::class);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('employee.last_name')->label('Employee')
                    ->formatStateUsing(fn (LeaveRequest $record) => $record->employee->full_name)
                    ->searchable(['last_name', 'first_name'])
                    ->visible(fn () => self::seesAll()),
                TextColumn::make('leaveType.code')->label('Type')->tooltip(fn (LeaveRequest $record) => $record->leaveType->name),
                TextColumn::make('starts_on')->date('M j, Y')->sortable(),
                TextColumn::make('ends_on')->date('M j, Y'),
                TextColumn::make('days')->numeric(1),
                TextColumn::make('reason')->placeholder('-')->limit(30),
                TextColumn::make('status')->badge(),
                TextColumn::make('reviewer.name')->label('Reviewed by')->placeholder('-')->toggleable(),
                TextColumn::make('review_remarks')->label('Remarks')->placeholder('-')->limit(30)->toggleable(),
                TextColumn::make('created_at')->label('Filed')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(LeaveStatus::class),
                SelectFilter::make('leave_type_id')->label('Leave type')->relationship('leaveType', 'name'),
            ])
            ->recordActions([
                Action::make('approve')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->authorize('approve')
                    ->schema([TextInput::make('remarks')->maxLength(255)])
                    ->action(function (LeaveRequest $record, array $data, Action $action) use ($service) {
                        try {
                            $service()->approve($record, auth()->user(), $data['remarks'] ?? null);
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not approved')->body(collect($e->errors())->flatten()->first())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title('Leave approved')->send();
                    }),
                Action::make('reject')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->authorize('approve')
                    ->schema([TextInput::make('remarks')->label('Reason for rejecting')->required()->maxLength(255)])
                    ->action(function (LeaveRequest $record, array $data) use ($service) {
                        $service()->reject($record, auth()->user(), $data['remarks']);
                        Notification::make()->success()->title('Leave rejected')->send();
                    }),
                Action::make('cancel')
                    ->label('Cancel')
                    ->color('gray')
                    ->authorize('cancel')
                    ->requiresConfirmation()
                    ->schema([TextInput::make('remarks')->maxLength(255)])
                    ->action(function (LeaveRequest $record, array $data) use ($service) {
                        $service()->cancel($record, auth()->user(), $data['remarks'] ?? null);
                        Notification::make()->success()->title('Leave cancelled')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageLeaveRequests::route('/')];
    }
}
