<?php

namespace App\Modules\Payroll\Filament\Resources\Overtimes;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\HR\Filament\Resources\Employees\EmployeeResource;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\Overtime;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Payroll > Overtime: approved overtime per employee and date (payroll.manage to change). Paid only to employees with
 * overtime pay on (HR > Employees) and in runs that pay overtime; entries in a posted payroll are locked.
 */
class OvertimeResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = Overtime::class;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?int $navigationSort = 25;

    protected static ?string $navigationLabel = 'Overtime';

    protected static ?string $modelLabel = 'overtime';

    protected static ?string $pluralModelLabel = 'overtime';

    protected static ?string $slug = 'payroll/overtime';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();

        return [
            ...$items,
            NavigationItem::make('Overtime Management')->group('Edtr')->sort(20)->icon(Heroicon::OutlinedClock)
                ->extraAttributes(['data-edtr-section' => true])->childItems($items),
        ];
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('payroll.view');
    }

    public static function canCreate(): bool
    {
        return (bool) auth()->user()?->can('payroll.manage');
    }

    public static function canEdit(Model $record): bool
    {
        /** @var Overtime $record */
        return self::canCreate() && ! $record->locked();
    }

    public static function canDelete(Model $record): bool
    {
        return self::canEdit($record);
    }

    public static function canRestore(Model $record): bool
    {
        return self::canEdit($record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Select::make('employee_id')->label('Employee')->required()->searchable()->columnSpanFull()
                ->options(fn () => Employee::query()->orderBy('last_name')->orderBy('first_name')->get()
                    ->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->employee_no} · {$e->full_name}".($e->overtime_pay ? '' : ' (overtime pay off)')])->all())
                ->live()->helperText(fn (Get $get) => self::overtimePayHelp($get('employee_id'))),
            DatePicker::make('work_date')->label('Date')->required()
                ->rules([
                    fn (Get $get, ?Model $record): Closure => function (string $attribute, $value, Closure $fail) use ($get): void {
                        if ($value && Overtime::isLocked((string) $value, (int) $get('employee_id') ?: null)) {
                            $fail('A posted payroll covers that date; reopen it first.');
                        }
                    },
                    fn (Get $get, ?Model $record): Closure => function (string $attribute, $value, Closure $fail) use ($get, $record): void {
                        $taken = Overtime::query()->where('employee_id', $get('employee_id'))->whereDate('work_date', (string) $value)
                            ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))->exists();
                        if ($value && $taken) {
                            $fail('That employee already has overtime on that date; edit it instead.');
                        }
                    },
                ]),
            TextInput::make('hours')->required()->numeric()->minValue(0.25)->maxValue(24)->step(0.25)->suffix('h'),
            TextInput::make('reason')->required()->maxLength(255)->placeholder('Enrollment week, school program'),
        ]);
    }

    /**
     * Under the employee field: whether the chosen employee is paid overtime, with a link to the employee's edit page
     * in HR > Employees (where Overtime pay (payroll) is turned on) when they are not.
     */
    public static function overtimePayHelp(mixed $employeeId): HtmlString
    {
        $employee = filled($employeeId) ? Employee::query()->find($employeeId) : null;
        if (! $employee) {
            $link = EmployeeResource::canViewAny() ? self::link(EmployeeResource::getUrl('index'), 'HR > Employees') : 'HR > Employees';

            return new HtmlString('Only employees with overtime pay turned on in '.($link === 'HR > Employees' ? e($link) : $link).' are paid.');
        }
        if ($employee->overtime_pay) {
            return new HtmlString('Overtime pay is on for this employee: this overtime is paid in the payroll covering the date.');
        }
        $where = e("HR > Employees > {$employee->full_name} > Edit, Government IDs and bank");
        $turnOn = EmployeeResource::canEdit($employee)
            ? self::link(EmployeeResource::getUrl('edit', ['record' => $employee]), 'Turn on overtime pay in HR > Employees')." ({$where})."
            : "Ask HR to turn on Overtime pay (payroll) in {$where}.";

        return new HtmlString('<span style="color: var(--warning-600)">Overtime pay is off for this employee, so this overtime is not paid.</span> '.$turnOn);
    }

    private static function link(string $url, string $label): string
    {
        return '<a href="'.e($url).'" class="fi-link" style="color: var(--primary-600); text-decoration: underline;">'.e($label).'</a>';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'creator']))
            ->defaultSort('work_date', 'desc')
            ->columns([
                TextColumn::make('work_date')->label('Date')->date('M j, Y')->sortable(),
                TextColumn::make('employee.full_name')->label('Employee')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('employee', fn ($e) => $e->where('last_name', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")->orWhere('employee_no', 'like', "%{$search}%"))),
                TextColumn::make('hours')->numeric(2)->suffix(' h')->alignEnd(),
                TextColumn::make('reason')->wrap(),
                IconColumn::make('employee.overtime_pay')->label('Overtime pay on')->boolean(),
                TextColumn::make('creator.name')->label('Entered by')->placeholder('-'),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()])
            ->emptyStateHeading('No overtime')
            ->emptyStateDescription('Add approved overtime; the payroll covering the date pays it.');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageOvertimes::route('/')];
    }
}
