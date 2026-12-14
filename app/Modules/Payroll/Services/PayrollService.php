<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Accounting\Services\BooksPostingService;
use App\Modules\Accounting\Services\JournalService;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmploymentContract;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Services\DtrReportService;
use App\Modules\HR\Services\LeaveService;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semi-monthly payroll (docs/modules/payroll.md): generate a run for a month and cut-off, recompute it while it is a
 * draft, adjust an employee's pay with one-off items, post it to the books, or reopen it.
 */
class PayrollService
{
    public function __construct(
        private DtrReportService $dtr,
        private LeaveService $leave,
        private ContributionService $contributions,
        private JournalService $journal,
        private BooksPostingService $books,
    ) {}

    /** @return array{from: Carbon, to: Carbon, pay_date: Carbon} */
    public static function period(int $year, int $month, int $cutoff): array
    {
        $start = Carbon::create($year, $month, 1)->startOfDay();
        $split = (int) config('payroll.first_cutoff_end', 15);
        $from = $cutoff === 1 ? $start : $start->copy()->day($split + 1);
        $to = $cutoff === 1 ? $start->copy()->day($split) : $start->copy()->endOfMonth()->startOfDay();

        return ['from' => $from, 'to' => $to, 'pay_date' => $to->copy()];
    }

    /** @throws ValidationException */
    public function generate(int $year, int $month, int $cutoff, ?User $by = null): PayrollRun
    {
        if (! in_array($cutoff, [1, 2], true) || $month < 1 || $month > 12) {
            throw ValidationException::withMessages(['cutoff' => 'Choose the month and the 1st or 2nd cut-off.']);
        }
        if (PayrollRun::query()->where(['period_year' => $year, 'period_month' => $month, 'cutoff' => $cutoff])->exists()) {
            throw ValidationException::withMessages(['cutoff' => 'There is already a payroll for that cut-off; open it to recompute.']);
        }
        $period = self::period($year, $month, $cutoff);

        return DB::transaction(function () use ($year, $month, $cutoff, $period, $by) {
            $run = PayrollRun::query()->create([
                'period_year' => $year, 'period_month' => $month, 'cutoff' => $cutoff,
                'period_from' => $period['from'], 'period_to' => $period['to'], 'pay_date' => $period['pay_date'],
                'status' => 'draft', 'generated_by' => ($by ?? auth()->user())?->id,
            ]);
            $this->compute($run);

            return $run;
        });
    }

    /** Computes every employee of a draft run again (DTR, leave, contracts and pay items may have changed); adjustments are kept. */
    public function recompute(PayrollRun $run): PayrollRun
    {
        $this->assertDraft($run);
        DB::transaction(fn () => $this->compute($run));

        return $run->refresh();
    }

    /**
     * One-off earnings and deductions of an employee in a draft run, then the line is computed again.
     *
     * @param  list<array{kind: string, name: string, amount: float|string, taxable?: bool}>  $items
     */
    public function adjust(PayrollLine $line, array $items): PayrollLine
    {
        $this->assertDraft($line->run);
        $items = collect($items)
            ->filter(fn ($i) => trim((string) ($i['name'] ?? '')) !== '' || (float) ($i['amount'] ?? 0) != 0)
            ->map(fn ($i) => [
                'kind' => ($i['kind'] ?? 'earning') === 'deduction' ? 'deduction' : 'earning',
                'name' => trim((string) ($i['name'] ?? '')),
                'amount' => round((float) ($i['amount'] ?? 0), 2),
                'taxable' => (bool) ($i['taxable'] ?? true),
            ])->values();
        if ($items->contains(fn ($i) => $i['name'] === '' || $i['amount'] <= 0)) {
            throw ValidationException::withMessages(['items' => 'Each item needs a name and an amount above zero.']);
        }
        $line->adjustments = $items->all();
        $line->save();
        DB::transaction(fn () => $this->compute($line->run, $line->employee_id));

        return $line->refresh();
    }

    /** @throws ValidationException */
    public function post(PayrollRun $run, ?User $by = null): PayrollRun
    {
        $this->assertDraft($run);
        $lines = $run->lines()->with('employee')->get();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['run' => 'The payroll has no employees.']);
        }
        if ($negative = $lines->first(fn (PayrollLine $l) => (float) $l->net < 0)) {
            throw ValidationException::withMessages(['run' => "{$negative->employee->full_name}'s net pay is below zero; adjust the deductions first."]);
        }

        return DB::transaction(function () use ($run, $lines, $by) {
            $sum = fn (string $column) => round((float) $lines->sum($column), 2);
            $governmentEr = round($sum('sss_er') + $sum('sss_ec') + $sum('philhealth_er') + $sum('pagibig_er'), 2);
            $er = round($governmentEr + $sum('peraa_er'), 2);
            $contributions = round($sum('sss_ee') + $sum('philhealth_ee') + $sum('pagibig_ee') + $governmentEr, 2);
            $entry = $this->journal->post([
                'entry_date' => $run->pay_date->toDateString(),
                'description' => "Payroll {$run->label}",
                'kind' => 'auto',
                'source_type' => 'payroll_run',
                'source_id' => $run->id,
                'reference' => 'PAYROLL-'.$run->id,
            ], [
                ['chart_account_id' => $this->books->account('salaries_expense'), 'debit' => $sum('gross')],
                ['chart_account_id' => $this->books->account('contributions_expense'), 'debit' => $er],
                ['chart_account_id' => $this->books->account('contributions_payable'), 'credit' => $contributions],
                ['chart_account_id' => $this->books->account('peraa_payable'), 'credit' => round($sum('peraa_ee') + $sum('peraa_er'), 2)],
                ['chart_account_id' => $this->books->account('withholding_tax_payable'), 'credit' => $sum('withholding_tax')],
                ['chart_account_id' => $this->books->account('payroll_deductions_payable'), 'credit' => $sum('other_deductions')],
                ['chart_account_id' => $this->books->account('salaries_payable'), 'credit' => $sum('net')],
            ], $by);
            $run->update(['status' => 'posted', 'posted_at' => now(), 'posted_by' => ($by ?? auth()->user())?->id, 'journal_entry_id' => $entry->id]);

            return $run->refresh();
        });
    }

    /** Reverses the books entry of a posted run and makes it a draft again. */
    public function reopen(PayrollRun $run, string $reason, ?User $by = null): PayrollRun
    {
        if (! $run->isPosted()) {
            throw ValidationException::withMessages(['reason' => 'Only a posted payroll can be reopened.']);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'Enter the reason for reopening.']);
        }

        return DB::transaction(function () use ($run, $reason, $by) {
            if ($run->journalEntry && ! $run->journalEntry->isReversed()) {
                $this->journal->reverse($run->journalEntry, max(today()->toDateString(), $run->pay_date->toDateString()), 'Payroll reopened: '.trim($reason), $by);
            }
            $run->update(['status' => 'draft', 'posted_at' => null, 'posted_by' => null, 'journal_entry_id' => null, 'remarks' => 'Reopened: '.trim($reason)]);

            return $run->refresh();
        });
    }

    public function delete(PayrollRun $run): void
    {
        $this->assertDraft($run);
        DB::transaction(function () use ($run) {
            $run->lines()->delete();
            $run->forceDelete();
        });
    }

    private function assertDraft(PayrollRun $run): void
    {
        if ($run->isPosted()) {
            throw ValidationException::withMessages(['run' => 'The payroll is posted; reopen it first.']);
        }
    }

    /** (Re)computes the lines of a run: every employee employed in the period with a contract, or only one. */
    private function compute(PayrollRun $run, ?int $onlyEmployeeId = null): void
    {
        $from = $run->period_from->copy();
        $to = $run->period_to->copy();
        $employees = $this->dtr->employees($onlyEmployeeId ? ['employee_id' => $onlyEmployeeId] : [], $from, $to)->get();
        $contracts = EmploymentContract::query()->whereIn('employee_id', $employees->modelKeys())
            ->whereDate('starts_on', '<=', $to)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from))
            ->orderBy('starts_on')->orderBy('id')->get()->groupBy('employee_id')->map->last();
        $employees = $employees->filter(fn (Employee $e) => $contracts->has($e->id))->values();
        $dtr = $this->dtr->build($employees, $from, $to)->keyBy(fn (array $r) => $r['employee']->id);
        $items = PayItem::query()->forRun($run)->whereIn('employee_id', $employees->modelKeys())->get()->groupBy('employee_id');
        $leave = LeaveRequest::query()->with('leaveType')->whereIn('employee_id', $employees->modelKeys())
            ->where('status', LeaveStatus::Approved->value)
            ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)
            ->get()->groupBy('employee_id');
        $existing = $run->lines()->get()->keyBy('employee_id');

        foreach ($employees as $employee) {
            $values = $this->line($run, $employee, $contracts[$employee->id], $dtr[$employee->id]['totals'] ?? [],
                $items->get($employee->id, collect()), $leave->get($employee->id, collect()), $existing->get($employee->id)?->adjustments ?? []);
            PayrollLine::query()->updateOrCreate(['payroll_run_id' => $run->id, 'employee_id' => $employee->id], $values);
        }
        if (! $onlyEmployeeId) {
            $run->lines()->whereNotIn('employee_id', $employees->modelKeys())->delete();
        }
    }

    /**
     * @param  array<string, int|float>  $dtr  DtrReportService totals (minutes)
     * @param  Collection<int, PayItem>  $items
     * @param  Collection<int, LeaveRequest>  $leave
     * @param  list<array<string, mixed>>  $adjustments
     * @return array<string, mixed>
     */
    private function line(PayrollRun $run, Employee $employee, EmploymentContract $contract, array $dtr, Collection $items, Collection $leave, array $adjustments): array
    {
        $from = $run->period_from->copy();
        $to = $run->period_to->copy();
        $rate = (float) $contract->rate;
        $basis = $contract->pay_basis;
        $general = $this->contributions->on($run->period_to)->general();
        $hoursPerDay = (float) ($general['hours_per_day'] ?? config('payroll.hours_per_day', 8));
        $dailyRate = match ($basis) {
            PayBasis::Monthly => $rate * 12 / (float) ($general['working_days_per_year'] ?? config('payroll.working_days_per_year', 261)),
            PayBasis::Daily => $rate,
            PayBasis::Hourly => $rate * $hoursPerDay,
        };
        $perMinute = $dailyRate / ($hoursPerDay * 60);
        [$paidLeave, $unpaidLeave] = $this->leaveDays($leave, $from, $to);
        $late = (int) ($dtr['late'] ?? 0);
        $undertime = (int) ($dtr['undertime'] ?? 0);
        $awol = (int) ($dtr['awol'] ?? 0);

        $deductions = [];
        if ($basis === PayBasis::Monthly) {
            $workdays = $this->leave->countDays($from, $to);
            $employed = collect(CarbonPeriod::create($from, $to))
                ->filter(fn (Carbon $d) => $employee->employedOn($d) && $this->leave->countDays($d, $d) > 0)->count();
            $basic = round($rate / 2 * ($workdays > 0 ? min(1, $employed / $workdays) : 1), 2);
            $deductions = [
                'Late' => $late * $perMinute,
                'Undertime' => $undertime * $perMinute,
                'Absences (AWOL)' => $awol * $perMinute,
                'Leave without pay ('.$unpaidLeave.' day'.($unpaidLeave == 1 ? '' : 's').')' => $unpaidLeave * $dailyRate,
            ];
        } elseif ($basis === PayBasis::Daily) {
            $days = (int) ($dtr['days_worked'] ?? 0) + $paidLeave;
            $basic = round($days * $dailyRate, 2);
            $deductions = ['Late' => $late * $perMinute, 'Undertime' => $undertime * $perMinute];
        } else {
            $basic = round(((int) ($dtr['worked'] ?? 0)) / 60 * $rate, 2);
        }
        $deductions = collect($deductions)->map(fn ($v) => round($v, 2))->filter(fn ($v) => $v > 0);
        $absence = round(min($basic, (float) $deductions->sum()), 2);

        $earnings = collect($items->where('kind', 'earning')->map(fn (PayItem $i) => ['name' => $i->name, 'amount' => (float) $i->amount, 'taxable' => $i->taxable])->values())
            ->merge(collect($adjustments)->where('kind', 'earning')->map(fn ($i) => ['name' => $i['name'], 'amount' => (float) $i['amount'], 'taxable' => (bool) ($i['taxable'] ?? true)]));
        $otherDeductions = collect($items->where('kind', 'deduction')->map(fn (PayItem $i) => ['name' => $i->name, 'amount' => (float) $i->amount])->values())
            ->merge(collect($adjustments)->where('kind', 'deduction')->map(fn ($i) => ['name' => $i['name'], 'amount' => (float) $i['amount']]));
        $gross = round($basic - $absence + $earnings->sum('amount'), 2);

        // Contributions on the month's pay: monthly-paid by the rate; others by both cut-offs' basic pay.
        $contributions = $this->contributions->on($run->period_to);
        $split = $general['contributions_on'] === 'split';
        $sss = $philhealth = $pagibig = ['ee' => 0.0, 'er' => 0.0, 'ec' => 0.0];
        $peraa = ['ee' => 0.0, 'er' => 0.0, 'ee_tax_exempt' => false];
        $monthly = null;
        if ($split || $run->cutoff === 2) {
            $monthly = $basis === PayBasis::Monthly ? $rate : ($split ? $basic * 2 : $basic + $this->firstCutoffBasic($run, $employee));
        }
        if ($monthly !== null && $monthly >= (float) $general['contributions_min_compensation']) {
            $share = fn (array $c) => $split ? array_map(fn ($v) => round($v / 2, 2), $c) : $c;
            $sss = $share($contributions->sss($monthly));
            $philhealth = $share($contributions->philhealth($monthly)) + ['ec' => 0.0];
            $pagibig = $share($contributions->pagibig($monthly)) + ['ec' => 0.0];
        }
        // PERAA members (a PERAA no. in HR): premiums on the basic monthly salary, with the government contributions.
        if ($monthly !== null && filled($employee->peraa_no)) {
            $peraa = $contributions->peraa($monthly);
            if ($split) {
                $peraa['ee'] = round($peraa['ee'] / 2, 2);
                $peraa['er'] = round($peraa['er'] / 2, 2);
            }
        }
        $governmentShare = round($sss['ee'] + $philhealth['ee'] + $pagibig['ee'], 2);
        $employeeShare = round($governmentShare + $peraa['ee'], 2);
        $taxable = max(0, round($gross - $earnings->where('taxable', false)->sum('amount') - $governmentShare - ($peraa['ee_tax_exempt'] ? $peraa['ee'] : 0), 2));
        $tax = $contributions->withholdingTax($taxable);
        $other = round((float) $otherDeductions->sum('amount'), 2);

        return [
            'pay_basis' => $basis->value,
            'rate' => $rate,
            'basic' => $basic,
            'absence_deduction' => $absence,
            'earnings' => round((float) $earnings->sum('amount'), 2),
            'gross' => $gross,
            'sss_ee' => $sss['ee'], 'sss_er' => $sss['er'], 'sss_ec' => $sss['ec'],
            'philhealth_ee' => $philhealth['ee'], 'philhealth_er' => $philhealth['er'],
            'pagibig_ee' => $pagibig['ee'], 'pagibig_er' => $pagibig['er'],
            'peraa_ee' => $peraa['ee'], 'peraa_er' => $peraa['er'],
            'withholding_tax' => $tax,
            'other_deductions' => $other,
            'net' => round($gross - $employeeShare - $tax - $other, 2),
            'details' => [
                'daily_rate' => round($dailyRate, 2),
                'dtr' => ['late' => $late, 'undertime' => $undertime, 'awol' => $awol, 'worked' => (int) ($dtr['worked'] ?? 0), 'days_worked' => (int) ($dtr['days_worked'] ?? 0)],
                'paid_leave_days' => $paidLeave,
                'unpaid_leave_days' => $unpaidLeave,
                'absences' => $deductions->map(fn ($v, $k) => ['name' => $k, 'amount' => $v])->values()->all(),
                'earnings' => $earnings->values()->all(),
                'deductions' => $otherDeductions->values()->all(),
                'taxable' => $taxable,
            ],
            'adjustments' => $adjustments,
        ];
    }

    /** @return array{0: float, 1: float} paid and unpaid approved leave days (working days) within the period */
    private function leaveDays(Collection $leave, Carbon $from, Carbon $to): array
    {
        $paid = $unpaid = 0.0;
        foreach ($leave as $request) {
            $start = $request->starts_on->max($from);
            $end = $request->ends_on->min($to);
            $days = $request->half_day ? $this->leave->countDays($start, $start, true) : $this->leave->countDays($start, $end);
            $request->leaveType?->is_paid === false ? $unpaid += $days : $paid += $days;
        }

        return [$paid, $unpaid];
    }

    private function firstCutoffBasic(PayrollRun $run, Employee $employee): float
    {
        return (float) PayrollLine::query()->where('employee_id', $employee->id)
            ->whereHas('run', fn ($q) => $q->where(['period_year' => $run->period_year, 'period_month' => $run->period_month, 'cutoff' => 1]))
            ->value('basic');
    }
}
