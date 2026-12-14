<?php

namespace App\Modules\Payroll\Filament\Pages;

use App\Modules\Accounts\Support\PageAccess;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Payroll > My Payslips (employee self-service): the signed-in employee's payslips from posted payroll (regular and
 * 13th month), with this year's totals and a PDF of each. Needs payroll.own_payslips and a login linked to an
 * employee record; drafts are never shown.
 */
class MyPayslips extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|UnitEnum|null $navigationGroup = 'Payroll';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'My Payslips';

    protected static ?string $title = 'My Payslips';

    protected static ?string $slug = 'payroll/my-payslips';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    public static function canAccess(): bool
    {
        return PageAccess::allows(static::class) && (bool) auth()->user()?->can('payroll.own_payslips');
    }

    public function getSubheading(): ?string
    {
        return $this->employee()
            ? 'Your payslips from posted payroll. Questions about your pay? Contact the payroll office.'
            : null;
    }

    public function employee(): ?Employee
    {
        return auth()->user()?->employee;
    }

    /** @return Builder<PayrollLine> posted lines of the signed-in employee (none when the login has no employee record) */
    public static function ownLines(): Builder
    {
        $employeeId = auth()->user()?->employee?->id;

        return PayrollLine::query()->where('employee_id', $employeeId ?? 0)
            ->whereHas('run', fn (Builder $query) => $query->where('status', 'posted'));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('payroll::my-payslips-summary')->viewData(fn () => $this->summary()),
            EmbeddedTable::make(),
        ]);
    }

    /** @return array{employee: ?Employee, year: int, totals: array<string, float>, count: int} */
    private function summary(): array
    {
        $year = (int) now()->year;
        $lines = self::ownLines()->whereHas('run', fn (Builder $query) => $query->where('period_year', $year))->get();

        return [
            'employee' => $this->employee(),
            'year' => $year,
            'count' => $lines->count(),
            'totals' => [
                'gross' => round((float) $lines->sum('gross'), 2),
                'contributions' => round((float) $lines->sum(fn (PayrollLine $l) => $l->employeeContributions()), 2),
                'tax' => round((float) $lines->sum('withholding_tax'), 2),
                'net' => round((float) $lines->sum('net'), 2),
            ],
        ];
    }

    public function table(Table $table): Table
    {
        $money = fn (string $name, string $label) => TextColumn::make($name)->label($label)->money('PHP')->alignEnd();

        return $table
            ->query(fn () => self::ownLines()->with('run')
                ->join('payroll_runs', 'payroll_runs.id', '=', 'payroll_lines.payroll_run_id')
                ->orderByDesc('payroll_runs.pay_date')->orderByDesc('payroll_runs.id')->select('payroll_lines.*'))
            ->columns([
                TextColumn::make('run.label')->label('Payroll'),
                TextColumn::make('run.pay_date')->label('Pay date')->date('M j, Y'),
                $money('gross', 'Gross pay'),
                TextColumn::make('deductions')->label('Deductions')->alignEnd()
                    ->state(fn (PayrollLine $l) => '₱'.number_format($l->totalDeductions(), 2)),
                $money('net', 'Net pay')->weight('bold'),
            ])
            ->filters([
                SelectFilter::make('year')->label('Year')
                    ->options(fn () => PayrollRun::query()->where('status', 'posted')->distinct()->orderByDesc('period_year')->pluck('period_year', 'period_year')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn ($q, $year) => $q->where('payroll_runs.period_year', $year))),
            ])
            ->recordActions([
                Action::make('payslip')->label('Payslip')->icon(Heroicon::OutlinedArrowDownTray)
                    ->url(fn (PayrollLine $l) => route('payroll-documents.payslip', $l), shouldOpenInNewTab: true),
            ])
            ->paginated([12, 24, 48])
            ->emptyStateHeading($this->employee() ? 'No payslips yet' : 'Your login isn\'t linked to an employee record')
            ->emptyStateDescription($this->employee()
                ? 'Payslips appear here once the payroll office posts the payroll.'
                : 'Ask HR to link your user account to your employee record.');
    }
}
