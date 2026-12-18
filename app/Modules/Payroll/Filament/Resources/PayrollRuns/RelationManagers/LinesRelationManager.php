<?php

namespace App\Modules\Payroll\Filament\Resources\PayrollRuns\RelationManagers;

use App\Modules\Payroll\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\PayrollService;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** The payroll register: each employee's pay in the run. */
class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Payroll register';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $money = fn (string $column, string $label) => TextColumn::make($column)->label($label)->numeric(2)->alignEnd()
            ->summarize(Sum::make()->numeric(2)->label(''))
            ->visible(fn () => $this->hasAmounts($column));

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employee')
                ->join('employees', 'employees.id', '=', 'payroll_lines.employee_id')
                ->orderBy('employees.last_name')->orderBy('employees.first_name')->select('payroll_lines.*'))
            ->paginated([25, 50, 100])
            ->searchPlaceholder('Search employee name or no.')
            ->columns([
                TextColumn::make('employee.employee_no')->label('Emp. no.')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('employees.employee_no', 'like', "%{$search}%")),
                TextColumn::make('employee.full_name')->label('Employee')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        foreach (preg_split('/[\s,]+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
                            $query->where(fn (Builder $q) => $q->where('employees.last_name', 'like', "%{$word}%")
                                ->orWhere('employees.first_name', 'like', "%{$word}%")->orWhere('employees.middle_name', 'like', "%{$word}%"));
                        }

                        return $query;
                    })
                    ->description(fn (PayrollLine $l) => new HtmlString(e(ucfirst($l->pay_basis).' ₱'.number_format((float) $l->rate, 2))
                        .collect([self::waivedDtrNote($l), self::unpaidOvertimeNote($l)])->filter()
                            ->map(fn (string $note) => '<br><span style="color: var(--warning-600)">'.e($note).'</span>')->implode(''))),
                $money('basic', 'Basic')->visible(true)->label(fn () => $this->run()->isThirteenthMonth() ? '13th month pay' : 'Basic')
                    ->description(fn (PayrollLine $l) => $this->run()->isThirteenthMonth()
                        ? '1/12 of ₱'.number_format((float) ($l->details['thirteenth_month']['basic_earned'] ?? 0), 2)
                            .(($l->details['thirteenth_month']['projected'] ?? 0) > 0 ? ' (₱'.number_format((float) $l->details['thirteenth_month']['projected'], 2).' projected)' : '')
                        : null),
                $money('absence_deduction', 'Late / absences'),
                $money('earnings', 'Other income'),
                $money('gross', 'Gross')->visible(true),
                $money('sss_ee', 'SSS'),
                $money('philhealth_ee', 'PhilHealth'),
                $money('pagibig_ee', 'Pag-IBIG'),
                $money('peraa_ee', 'PERAA'),
                $money('withholding_tax', 'Tax'),
                $money('other_deductions', 'Other ded.'),
                $money('net', 'Net pay')->visible(true)->weight('bold')->color(fn ($state) => (float) $state < 0 ? 'danger' : null),
            ])
            ->recordActions([
                Action::make('adjust')->label('Adjust')->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn () => ! $this->run()->isPosted() && PayrollRunResource::canManage())
                    ->modalHeading(fn (PayrollLine $l) => 'One-off pay items: '.$l->employee->full_name)
                    ->fillForm(fn (PayrollLine $l) => ['items' => $l->adjustments ?? []])
                    ->schema([
                        Repeater::make('items')->hiddenLabel()->defaultItems(0)->addActionLabel('Add item')->columns(4)->schema([
                            Select::make('kind')->options(PayItem::KINDS)->required()->default('earning'),
                            TextInput::make('name')->required()->maxLength(150)->placeholder('Overload pay, cash advance'),
                            TextInput::make('amount')->required()->numeric()->minValue(0.01)->prefix('₱'),
                            Toggle::make('taxable')->default(true)->inline(false),
                        ]),
                    ])
                    ->action(function (PayrollLine $record, array $data) {
                        try {
                            app(PayrollService::class)->adjust($record, $data['items'] ?? []);
                            Notification::make()->success()->title('Pay recomputed')->send();
                        } catch (ValidationException $e) {
                            Notification::make()->danger()->title('Not saved')->body(collect($e->errors())->flatten()->first())->send();
                        }
                    }),
                Action::make('payslip')->label('Payslip')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                    ->url(fn (PayrollLine $l) => route('payroll-documents.payslip', $l), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading('No employees')
            ->emptyStateDescription('No employee has a contract in force in this period.');
    }

    /** What late, undertime, AWOL or leave without pay was not deducted, and why, if DTR deductions were left out. */
    public static function waivedDtrNote(PayrollLine $line): ?string
    {
        $reason = match ($line->details['dtr_deductions_waived'] ?? null) {
            'employee' => 'DTR deductions are off for this employee (HR > Employees)',
            'run' => 'DTR deductions are off for this payroll (Recompute)',
            'consultant' => 'Consultants have no DTR deductions',
            default => null,
        };
        $dtr = $line->details['dtr'] ?? [];
        $leave = (float) ($line->details['unpaid_leave_days'] ?? 0);
        $parts = collect([
            (int) ($dtr['late'] ?? 0) > 0 ? ((int) $dtr['late']).' min late' : null,
            (int) ($dtr['undertime'] ?? 0) > 0 ? ((int) $dtr['undertime']).' min undertime' : null,
            (int) ($dtr['awol'] ?? 0) > 0 ? ((int) $dtr['awol']).' min AWOL' : null,
            $leave > 0 ? rtrim(rtrim(number_format($leave, 2), '0'), '.').' day'.($leave == 1 ? '' : 's').' leave without pay' : null,
        ])->filter();

        return $reason && $parts->isNotEmpty() ? $parts->implode(', ')." not deducted: {$reason}" : null;
    }

    /** Why an employee's approved overtime in the period was not paid, if it was not. */
    public static function unpaidOvertimeNote(PayrollLine $line): ?string
    {
        $overtime = $line->details['overtime'] ?? [];
        $hours = (float) ($overtime['hours'] ?? 0);
        $reason = match ($overtime['unpaid'] ?? null) {
            'employee' => 'overtime pay is off for this employee (HR > Employees)',
            'run' => 'overtime pay is off for this payroll (Recompute)',
            default => null,
        };

        return $hours > 0 && $reason ? rtrim(rtrim(number_format($hours, 2), '0'), '.')." h overtime not paid: {$reason}" : null;
    }

    /** @var array<string, bool>|null amount columns with any amount in the run */
    private ?array $columnsWithAmounts = null;

    /** Whether any employee in the run has an amount in the column; columns with none are left out of the table. */
    private function hasAmounts(string $column): bool
    {
        if ($this->columnsWithAmounts === null) {
            $columns = ['basic', 'absence_deduction', 'earnings', 'sss_ee', 'philhealth_ee', 'pagibig_ee', 'peraa_ee', 'withholding_tax', 'other_deductions'];
            $row = $this->run()->lines()->toBase()
                ->selectRaw(collect($columns)->map(fn (string $c) => "sum(case when {$c} <> 0 then 1 else 0 end) as {$c}")->implode(', '))
                ->first();
            $this->columnsWithAmounts = collect($columns)->mapWithKeys(fn (string $c) => [$c => (int) ($row->{$c} ?? 0) > 0])->all();
        }

        return $this->columnsWithAmounts[$column] ?? true;
    }

    private function run(): PayrollRun
    {
        /** @var PayrollRun */
        return $this->getOwnerRecord();
    }
}
