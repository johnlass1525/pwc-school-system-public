<?php

namespace App\Modules\HR\Filament\Resources\LeaveRequests;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\LeaveInterval;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Models\LeaveType;
use App\Modules\HR\Policies\LeaveRequestPolicy;
use App\Modules\HR\Services\LeaveService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeaveRequestResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = LeaveRequest::class;

    protected static bool $shouldRegisterNavigation = false;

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
        if (! LeaveRequestPolicy::canReviewApplications(auth()->user())) {
            return null;
        }

        $pending = LeaveRequest::query()->where('status', LeaveStatus::Pending)->count();

        return $pending ? (string) $pending : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([self::leaveTypeField(), ...self::dateFields()]);
    }

    /** @param  (Closure(): ?Employee)|null  $resolveEmployee */
    public static function leaveTypeField(?Closure $resolveEmployee = null): Select
    {
        return Select::make('leave_type_id')->label('Apply for')->required()
            ->rule(Rule::exists(LeaveType::class, 'id')->withoutTrashed())
            ->options(function (?LeaveRequest $record) use ($resolveEmployee): array {
                $employee = $resolveEmployee === null ? $record?->employee : $resolveEmployee();

                return $employee ? LeaveType::query()->availableTo($employee)->orderBy('code')->pluck('name', 'id')->all() : [];
            });
    }

    public static function dateFields(): array
    {
        return [
            DatePicker::make('starts_on')->label('From')->required()->default(now())->live(),
            DatePicker::make('ends_on')->label('To')->required()->default(now())->afterOrEqual('starts_on')->live(),
            Toggle::make('half_day')->label('Half day')->inline(false)->live(),
            TextEntry::make('days_applied')->label('Days applied')->state(fn (Get $get): ?float => self::requestedDays($get))
                ->numeric(2)->placeholder('—'),
            Textarea::make('reason')->label('Explanation / Reason')->maxLength(255)->rows(2)->columnSpanFull(),
        ];
    }

    public static function employeeProfile(Employee $employee, bool $showPhoto = false): array
    {
        return [
            Grid::make(['default' => 2, 'lg' => $showPhoto ? 6 : 5])->schema([
                TextEntry::make('profile_employee_name')->label('Employee name')->state($employee->full_name),
                TextEntry::make('profile_employee_no')->label('Employee ID')->state($employee->employee_no),
                TextEntry::make('profile_office')->label('College / Office')
                    ->state(collect([$employee->college, $employee->department?->name])->filter()->unique()->join(' / '))->placeholder('—'),
                TextEntry::make('profile_position')->label('Position')->state($employee->position?->title)->placeholder('—'),
                TextEntry::make('profile_employment_status')->label('Employment status')->state($employee->employment_status?->getLabel()),
                ...($showPhoto && $employee->photo_path ? [
                    ImageEntry::make('profile_photo')->hiddenLabel()->disk('public')->imageHeight(72)->state($employee->photo_path),
                ] : []),
            ]),
        ];
    }

    private static function requestedDays(Get $get): ?float
    {
        $start = $get('starts_on');
        $end = $get('ends_on');
        if (! is_string($start) || ! is_string($end)
            || ! Carbon::canBeCreatedFromFormat($start, 'Y-m-d') || ! Carbon::canBeCreatedFromFormat($end, 'Y-m-d')
            || $end < $start
            || ($get('half_day') && $start !== $end)) {
            return null;
        }

        $from = Carbon::parse($start);
        $to = Carbon::parse($end);

        return LeaveInterval::yearFor($from) === LeaveInterval::yearFor($to)
            ? app(LeaveService::class)->countDays($from, $to, (bool) $get('half_day'))
            : null;
    }

    public static function table(Table $table): Table
    {
        $service = fn () => app(LeaveService::class);

        return $table
            ->emptyStateHeading('No leave applications')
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
                SelectFilter::make('leave_type_id')->label('Leave type')->relationship('leaveType', 'name', function (Builder $query): Builder {
                    $employee = auth()->user()?->employee;

                    return $employee && ! self::seesAll() ? $query->availableTo($employee) : $query;
                }),
            ])
            ->recordActions([
                Action::make('viewApplication')->label('View Application')->icon(Heroicon::OutlinedEye)->authorize('view')
                    ->modalHeading('Leave application')->modalSubmitAction(false)
                    ->schema(fn (LeaveRequest $record): array => [
                        TextEntry::make('reason')->label('Explanation / Reason')->state($record->reason)->placeholder('—'),
                        TextEntry::make('leave_address')->label('Address while on leave')->state($record->leave_address)->placeholder('—'),
                        TextEntry::make('leave_phone')->label('Telephone')->state($record->leave_phone)->placeholder('—'),
                        TextEntry::make('leave_mobile')->label('Mobile')->state($record->leave_mobile)->placeholder('—'),
                    ]),
                Action::make('amendLeave')->label('Edit Pending Leave')->authorize('amend')
                    ->visible(fn (LeaveRequest $record): bool => $record->status === LeaveStatus::Pending
                        && $record->employee->isEligibleForLeave() && (bool) auth()->user()?->can('hr.manage'))
                    ->fillForm(fn (LeaveRequest $record): array => $record->only('leave_type_id', 'starts_on', 'ends_on', 'half_day', 'reason'))
                    ->schema([self::leaveTypeField(), ...self::dateFields()])
                    ->action(function (LeaveRequest $record, array $data, Action $action) use ($service): void {
                        abort_unless(self::canAccess() && auth()->user()?->can('hr.manage'), 403);
                        try {
                            $service()->amendPending(
                                $record,
                                LeaveType::query()->findOrFail($data['leave_type_id']),
                                $data['starts_on'],
                                $data['ends_on'],
                                (bool) ($data['half_day'] ?? false),
                                $data['reason'] ?? null,
                            );
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Leave update could not be saved')
                                ->body(collect($exception->errors())->flatten()->first())->send();
                            $action->halt();
                        }

                        Notification::make()->success()->title('Pending leave updated')->send();
                    }),
                Action::make('approve')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->authorize('approve')
                    ->visible(fn (LeaveRequest $record): bool => $record->employee->isEligibleForLeave()
                        && $record->leaveType->isAvailableTo($record->employee))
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
                    ->authorize('reject')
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
        return [
            'index' => Pages\ManageLeaveRequests::route('/'),
            'manual-update' => Pages\ManualLeaveUpdate::route('/manual-update'),
        ];
    }
}
