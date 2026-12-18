<?php

namespace App\Modules\Payroll\Filament\Resources\PayrollRuns;

use App\Modules\Accounts\Support\ChecksPageAccess;
use App\Modules\Payroll\Models\PayrollRun;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Payroll > Payroll Runs: semi-monthly payrolls, computed from contracts, DTR, leave and pay items, then posted. */
class PayrollRunResource extends Resource
{
    use ChecksPageAccess;

    protected static ?string $model = PayrollRun::class;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Payroll Runs';

    protected static ?string $modelLabel = 'payroll';

    protected static ?string $slug = 'payroll/runs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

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
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canManage(): bool
    {
        return (bool) auth()->user()?->can('payroll.manage');
    }

    public static function canPost(): bool
    {
        return (bool) auth()->user()?->can('payroll.post');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('period_year')->orderByDesc('period_month')->orderByDesc('cutoff'))
            ->columns([
                TextColumn::make('label')->label('Payroll period'),
                TextColumn::make('pay_date')->label('Pay date')->date('M j, Y'),
                TextColumn::make('lines_count')->counts('lines')->label('Employees')->alignEnd(),
                TextColumn::make('lines_sum_gross')->sum('lines', 'gross')->label('Gross pay')->money('PHP')->alignEnd(),
                TextColumn::make('lines_sum_net')->sum('lines', 'net')->label('Net pay')->money('PHP')->alignEnd(),
                TextColumn::make('status')->badge()->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => $state === 'posted' ? 'success' : 'warning'),
            ])
            ->filters([
                SelectFilter::make('period_year')->label('Year')
                    ->options(fn () => PayrollRun::query()->distinct()->orderByDesc('period_year')->pluck('period_year', 'period_year')->all()),
                SelectFilter::make('type')->options(PayrollRun::TYPES),
                SelectFilter::make('payees')->label('Paid to')->options(PayrollRun::PAYEES),
                SelectFilter::make('status')->options(['draft' => 'Draft', 'posted' => 'Posted']),
            ])
            ->recordActions([ViewAction::make()->label('Open')])
            ->recordUrl(fn (PayrollRun $r) => static::getUrl('view', ['record' => $r]))
            ->emptyStateHeading('No payroll yet')
            ->emptyStateDescription('Click New payroll and choose the month and cut-off.');
    }

    public static function getRelations(): array
    {
        return [RelationManagers\LinesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPayrollRuns::route('/'),
            'view' => Pages\ViewPayrollRun::route('/{record}'),
        ];
    }
}
