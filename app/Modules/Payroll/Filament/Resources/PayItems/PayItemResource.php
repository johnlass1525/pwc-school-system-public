<?php

namespace App\Modules\Payroll\Filament\Resources\PayItems;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\PayItem;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/** Payroll > Pay Items: recurring allowances and deductions per employee (payroll.manage to change). */
class PayItemResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = PayItem::class;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Pay Items';

    protected static ?string $modelLabel = 'pay item';

    protected static ?string $slug = 'payroll/pay-items';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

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
        return self::canCreate();
    }

    public static function canDelete(Model $record): bool
    {
        return self::canCreate();
    }

    public static function canRestore(Model $record): bool
    {
        return self::canCreate();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('employee_id')->label('Employee')->required()->searchable()->columnSpanFull()
                ->options(fn () => Employee::query()->orderBy('last_name')->orderBy('first_name')->get()
                    ->mapWithKeys(fn (Employee $e) => [$e->id => "{$e->employee_no} · {$e->full_name}"])->all()),
            Select::make('kind')->options(PayItem::KINDS)->required()->default('earning')->live(),
            TextInput::make('name')->required()->maxLength(150)->placeholder('Rice allowance, SSS loan, Pag-IBIG loan'),
            TextInput::make('amount')->label('Amount per cut-off')->required()->numeric()->minValue(0.01)->prefix('₱'),
            Select::make('cutoff')->label('Paid on')->options(PayItem::CUTOFFS)->required()->default('both'),
            Toggle::make('taxable')->default(true)->visible(fn (Get $get) => $get('kind') === 'earning')
                ->helperText('Off for non-taxable (de minimis) allowances.'),
            DatePicker::make('starts_on')->label('From'),
            DatePicker::make('ends_on')->label('Until')->afterOrEqual('starts_on'),
            TextInput::make('remarks')->maxLength(255)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employee'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('employee.full_name')->label('Employee')
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('employee', fn ($e) => $e->where('last_name', 'like', "%{$search}%")
                        ->orWhere('first_name', 'like', "%{$search}%")->orWhere('employee_no', 'like', "%{$search}%"))),
                TextColumn::make('kind')->formatStateUsing(fn (string $state) => PayItem::KINDS[$state] ?? $state)->badge()
                    ->color(fn (string $state) => $state === 'earning' ? 'success' : 'warning'),
                TextColumn::make('name')->searchable(),
                TextColumn::make('amount')->money('PHP')->alignEnd(),
                TextColumn::make('cutoff')->label('Paid on')->formatStateUsing(fn (string $state) => PayItem::CUTOFFS[$state] ?? $state),
                IconColumn::make('taxable')->boolean(),
                TextColumn::make('starts_on')->label('From')->date('M j, Y')->placeholder('-'),
                TextColumn::make('ends_on')->label('Until')->date('M j, Y')->placeholder('-'),
            ])
            ->filters([SelectFilter::make('kind')->options(PayItem::KINDS), TrashedFilter::make()])
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()])
            ->emptyStateHeading('No pay items')
            ->emptyStateDescription('Add recurring allowances (e.g. rice, transportation) and deductions (e.g. SSS or Pag-IBIG loans).');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePayItems::route('/')];
    }
}
