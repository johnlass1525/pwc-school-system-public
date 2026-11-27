<?php

namespace App\Modules\HR\Filament\Resources\AttendanceLogs;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\HR\Models\AttendanceLog;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\AttendanceService;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class AttendanceLogResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = AttendanceLog::class;

    protected static ?string $navigationLabel = 'Attendance';

    protected static ?string $modelLabel = 'attendance record';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'HR';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('employee_id')->label('Employee')->required()->searchable()
                ->options(fn () => Employee::query()->active()->orderBy('last_name')->get()
                    ->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->full_name} ({$e->employee_no})"]))
                ->disabledOn('edit'),
            DatePicker::make('work_date')->label('Date')->required()->default(now())->maxDate(now())->disabledOn('edit'),
            TimePicker::make('time_in')->seconds(false),
            TimePicker::make('time_out')->seconds(false)->after('time_in'),
            TextInput::make('remarks')->maxLength(255)->columnSpanFull()->placeholder('e.g. Forgot to punch out; seminar'),
        ]);
    }

    /** Save through AttendanceService so late/undertime are recomputed; marks the day as manual. */
    public static function saveManual(array $data, ?AttendanceLog $record = null): Model
    {
        return app(AttendanceService::class)->record(
            Employee::query()->findOrFail($record?->employee_id ?? $data['employee_id']),
            $record ? $record->work_date->toDateString() : $data['work_date'],
            $data['time_in'] ?? null,
            $data['time_out'] ?? null,
            'manual',
            $data['remarks'] ?? null,
        );
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employee'))
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')->label('Date')->date('D, M j, Y')->sortable(),
                TextColumn::make('employee.last_name')->label('Employee')
                    ->formatStateUsing(fn (AttendanceLog $record) => $record->employee->full_name)
                    ->searchable(['last_name', 'first_name']),
                TextColumn::make('time_in')->time('g:i A')->placeholder('-'),
                TextColumn::make('time_out')->time('g:i A')->placeholder('-'),
                TextColumn::make('minutes_late')->label('Late (min)')->sortable()->color(fn ($state) => $state > 0 ? 'danger' : null),
                TextColumn::make('minutes_undertime')->label('Undertime (min)')->color(fn ($state) => $state > 0 ? 'warning' : null),
                TextColumn::make('source')->badge()->color(fn ($state) => $state === 'manual' ? 'warning' : 'gray'),
                TextColumn::make('remarks')->placeholder('-')->limit(30),
            ])
            ->filters([
                Filter::make('dates')
                    ->schema([
                        DatePicker::make('from')->default(now()->startOfMonth()),
                        DatePicker::make('until')->default(now()),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('work_date', '>=', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate('work_date', '<=', $d))),
                SelectFilter::make('employee_id')->label('Employee')->searchable()
                    ->options(fn () => Employee::query()->orderBy('last_name')->get()->mapWithKeys(fn (Employee $e) => [$e->id => $e->full_name])),
                TernaryFilter::make('late')->label('Late')
                    ->queries(
                        true: fn (Builder $query) => $query->where('minutes_late', '>', 0),
                        false: fn (Builder $query) => $query->where('minutes_late', 0),
                    ),
                SelectFilter::make('source')->options(['biometric' => 'Biometric', 'manual' => 'Manual']),
            ])
            ->recordActions([
                EditAction::make()->using(fn (AttendanceLog $record, array $data) => self::saveManual($data, $record)),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAttendanceLogs::route('/')];
    }
}
