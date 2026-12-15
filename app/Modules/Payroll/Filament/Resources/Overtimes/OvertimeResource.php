<?php

namespace App\Modules\Payroll\Filament\Resources\Overtimes;

use App\Modules\Accounts\Support\ChecksPageAccess;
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
                ->helperText('Only employees with overtime pay turned on in HR > Employees are paid.'),
            DatePicker::make('work_date')->label('Date')->required()
                ->rules([
                    fn (?Model $record): Closure => function (string $attribute, $value, Closure $fail): void {
                        if ($value && Overtime::isLocked((string) $value)) {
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
