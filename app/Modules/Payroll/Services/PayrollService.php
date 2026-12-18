<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Accounting\Services\BooksPostingService;
use App\Modules\Accounting\Services\JournalService;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\LeaveStatus;
use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmploymentContract;
use App\Modules\HR\Models\LeaveRequest;
use App\Modules\HR\Services\DtrReportService;
use App\Modules\HR\Services\LeaveService;
use App\Modules\Payroll\Models\LoanPayment;
use App\Modules\Payroll\Models\Overtime;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semi-monthly payroll (docs/modules/payroll.md): generate a run for a month and cut-off, or the 13th month pay of a
 * year; recompute it while it is a draft, adjust an employee's pay with one-off items, post it to the books, or
 * reopen it.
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

    /**
     * A regular payroll of a cut-off, for employees or for consultants (contracts with status consultant).
     *
     * @throws ValidationException
     */
    public function generate(int $year, int $month, int $cutoff, ?User $by = null, bool $dtrDeductions = true, bool $overtimePay = true, string $payees = 'employees'): PayrollRun
    {
        if (! in_array($cutoff, [1, 2], true) || $month < 1 || $month > 12) {
            throw ValidationException::withMessages(['cutoff' => 'Choose the month and the 1st or 2nd cut-off.']);
        }
        if (! isset(PayrollRun::PAYEES[$payees])) {
            throw ValidationException::withMessages(['payees' => 'Choose employees or consultants.']);
        }
        if (PayrollRun::query()->where(['type' => 'regular', 'payees' => $payees, 'period_year' => $year, 'period_month' => $month, 'cutoff' => $cutoff])->exists()) {
            throw ValidationException::withMessages(['cutoff' => 'There is already a'.($payees === 'consultants' ? ' consultant' : '').' payroll for that cut-off; open it to recompute.']);
        }
        $period = self::period($year, $month, $cutoff);
        if ($payees === 'consultants') {
            $dtrDeductions = false;
        }

        return DB::transaction(function () use ($year, $month, $cutoff, $period, $by, $dtrDeductions, $overtimePay, $payees) {
            $run = PayrollRun::query()->create([
                'payees' => $payees, 'period_year' => $year, 'period_month' => $month, 'cutoff' => $cutoff, 'dtr_deductions' => $dtrDeductions, 'overtime_pay' => $overtimePay,
                'period_from' => $period['from'], 'period_to' => $period['to'], 'pay_date' => $period['pay_date'],
                'status' => 'draft', 'generated_by' => ($by ?? auth()->user())?->id,
            ]);
            $this->compute($run);

            return $run;
        });
    }

    /**
     * 13th month pay (PD 851), paid in two halves a year: 1/12 of the basic salary each employee earned in January to
     * May (1st half) or June to December (2nd half, paid on or before December 24).
     *
     * @throws ValidationException
     */
    public function generateThirteenthMonth(int $year, int $half = 2, ?string $payDate = null, ?User $by = null): PayrollRun
    {
        if (! isset(PayrollRun::THIRTEENTH_MONTH_HALVES[$half])) {
            throw ValidationException::withMessages(['half' => 'Choose the 1st half (January to May) or the 2nd half (June to December).']);
        }
        ['from' => $fromMonth, 'to' => $toMonth, 'label' => $label] = PayrollRun::THIRTEENTH_MONTH_HALVES[$half];
        if (PayrollRun::query()->where(['type' => 'thirteenth_month', 'period_year' => $year, 'cutoff' => $half])->exists()) {
            throw ValidationException::withMessages(['year' => "There is already a 13th month payroll for {$year}, {$label}; open it to recompute."]);
        }
        $payDate = Carbon::parse($payDate ?: PayrollRun::thirteenthMonthPayDate($year, $half))->startOfDay();
        if ($payDate->year !== $year && $payDate->year !== $year + 1) {
            throw ValidationException::withMessages(['pay_date' => 'Choose a pay date in that year.']);
        }

        return DB::transaction(function () use ($year, $half, $fromMonth, $toMonth, $payDate, $by) {
            $run = PayrollRun::query()->create([
                'type' => 'thirteenth_month', 'period_year' => $year, 'period_month' => $toMonth, 'cutoff' => $half,
                'period_from' => Carbon::create($year, $fromMonth, 1), 'period_to' => Carbon::create($year, $toMonth, 1)->endOfMonth()->startOfDay(),
                'pay_date' => $payDate, 'status' => 'draft', 'generated_by' => ($by ?? auth()->user())?->id,
            ]);
            $this->computeThirteenthMonth($run);

            return $run;
        });
    }

    /** Computes every employee of a draft run again (DTR, leave, contracts and pay items may have changed); adjustments are kept. */
    public function recompute(PayrollRun $run, ?bool $dtrDeductions = null, ?bool $overtimePay = null): PayrollRun
    {
        $this->assertDraft($run);
        DB::transaction(function () use ($run, $dtrDeductions, $overtimePay) {
            $options = array_filter(['dtr_deductions' => $dtrDeductions, 'overtime_pay' => $overtimePay], fn ($v) => $v !== null);
            if ($options && ! $run->isThirteenthMonth()) {
                $run->fill($options);
                if ($run->isDirty()) {
                    $run->save();
                }
            }
            $this->compute($run);
        });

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
            $payExpense = $run->isThirteenthMonth() ? 'thirteenth_month_expense' : ($run->isForConsultants() ? 'consultant_fees_expense' : 'salaries_expense');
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
                ['chart_account_id' => $this->books->account($payExpense), 'debit' => $sum('gross')],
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

    /**
     * Skips a pay item in a cut-off, or deducts it again there if it was skipped. A draft payroll of that cut-off is
     * computed again for the employee.
     *
     * @return bool true when the cut-off is now skipped
     */
    public function toggleSkip(PayItem $item, int $year, int $month, int $cutoff, ?string $reason = null, ?User $by = null): bool
    {
        $run = PayrollRun::regularFor($item->employee, $year, $month, $cutoff);
        if ($run?->isPosted()) {
            throw ValidationException::withMessages(['cutoff' => 'That cut-off is already posted; reopen the payroll first.']);
        }

        return DB::transaction(function () use ($item, $year, $month, $cutoff, $reason, $by, $run) {
            $skip = $item->skips()->where('period_year', $year)->where('period_month', $month)->where('cutoff', $cutoff)->first();
            if ($skip) {
                $skip->delete();
            } else {
                $item->skips()->create(['period_year' => $year, 'period_month' => $month, 'cutoff' => $cutoff,
                    'reason' => filled($reason) ? trim($reason) : null, 'created_by' => ($by ?? auth()->user())?->id]);
            }
            if ($run) {
                $this->compute($run, $item->employee_id);
            }

            return ! $skip;
        });
    }

    /**
     * Records an advance or full payment of a loan: outside payroll (cash / bank; amount, date, reference) or through
     * payroll in a cut-off not yet posted (an amount, or the whole balance, deducted there instead of the usual
     * amount). Draft payrolls are computed again for the employee.
     *
     * @param  array{method: string, full_balance?: bool, amount?: float|string|null, paid_on?: string|null, reference?: string|null, period?: string|null, remarks?: string|null}  $data
     */
    public function payLoan(PayItem $item, array $data, ?User $by = null): LoanPayment
    {
        if (! $item->isLoan() || $item->trashed()) {
            throw ValidationException::withMessages(['amount' => 'Only a loan can be paid in advance.']);
        }
        $method = ($data['method'] ?? '') === 'payroll' ? 'payroll' : 'cash';
        $full = (bool) ($data['full_balance'] ?? false);
        $balance = (float) $item->balance();
        if ($balance <= 0) {
            throw ValidationException::withMessages(['amount' => 'The loan is already paid.']);
        }
        $amount = $full ? null : round((float) ($data['amount'] ?? 0), 2);
        if (! $full && ($amount <= 0 || $amount > $balance)) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above zero and not over the balance of '.number_format($balance, 2).'.']);
        }
        $values = ['method' => $method, 'full_balance' => $full, 'remarks' => filled($data['remarks'] ?? null) ? trim($data['remarks']) : null,
            'created_by' => ($by ?? auth()->user())?->id];
        if ($method === 'cash') {
            if (blank($data['paid_on'] ?? null)) {
                throw ValidationException::withMessages(['paid_on' => 'Enter the date paid.']);
            }
            $values += ['amount' => $full ? $balance : $amount, 'paid_on' => $data['paid_on'], 'reference' => filled($data['reference'] ?? null) ? trim($data['reference']) : null];
        } else {
            [$year, $month, $cutoff] = array_map('intval', explode('-', (string) ($data['period'] ?? '')) + [0, 0, 0]);
            if ($year < 2000 || $month < 1 || $month > 12 || ! in_array($cutoff, [1, 2], true)) {
                throw ValidationException::withMessages(['period' => 'Choose the cut-off.']);
            }
            $run = PayrollRun::regularFor($item->employee, $year, $month, $cutoff);
            if ($run?->isPosted()) {
                throw ValidationException::withMessages(['period' => 'That cut-off is already posted; reopen the payroll first.']);
            }
            if ($item->payrollPaymentFor($year, $month, $cutoff)) {
                throw ValidationException::withMessages(['period' => 'A payment is already set for that cut-off; cancel it first.']);
            }
            $values += ['amount' => $amount, 'period_year' => $year, 'period_month' => $month, 'cutoff' => $cutoff];
        }

        return DB::transaction(function () use ($item, $values) {
            $payment = $item->payments()->create($values);
            $this->recomputeDrafts($item);

            return $payment;
        });
    }

    /** Cancels a loan payment (outside payroll, or through payroll in a cut-off not yet posted). */
    public function cancelLoanPayment(LoanPayment $payment): void
    {
        if (! $payment->isCash()) {
            $run = PayrollRun::regularFor($payment->payItem->employee, $payment->period_year, $payment->period_month, $payment->cutoff);
            if ($run?->isPosted()) {
                throw ValidationException::withMessages(['payment' => 'That cut-off is already posted; reopen the payroll first.']);
            }
        }
        DB::transaction(function () use ($payment) {
            $payment->delete();
            $this->recomputeDrafts($payment->payItem);
        });
    }

    /** Computes the employee's pay again in every draft regular payroll. */
    private function recomputeDrafts(PayItem $item): void
    {
        PayrollRun::query()->where('type', 'regular')->where('status', 'draft')->get()
            ->each(fn (PayrollRun $run) => $this->compute($run, $item->employee_id));
    }

    /**
     * A pay item deduction in a run. A loan is capped at its balance after the other payrolls and the payments outside
     * payroll, and left out once paid; a payment through payroll set for the cut-off replaces the usual amount.
     *
     * @return array{name: string, amount: float, pay_item_id: int, balance?: float, payment?: string}|null
     */
    private function deduction(PayItem $item, PayrollRun $run): ?array
    {
        $amount = (float) $item->amount;
        if (! $item->isLoan()) {
            return ['name' => $item->name, 'amount' => $amount, 'pay_item_id' => $item->id];
        }
        $remaining = round((float) $item->loan_amount - $item->deducted(false, $run->id) - $item->paidOutside(), 2);
        $payment = $item->payrollPaymentFor($run->period_year, $run->period_month, $run->cutoff);
        if ($payment) {
            $amount = $payment->full_balance ? $remaining : (float) $payment->amount;
        }
        $amount = round(min($amount, $remaining), 2);
        $name = $item->name.($payment ? ($payment->full_balance || $amount >= $remaining ? ' (full payment)' : ' (advance payment)') : '');

        return $amount > 0 ? ['name' => $name, 'amount' => $amount, 'pay_item_id' => $item->id, 'balance' => round($remaining - $amount, 2),
            ...($payment ? ['payment' => $payment->full_balance ? 'full' : 'advance'] : [])] : null;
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
        if ($run->isThirteenthMonth()) {
            $this->computeThirteenthMonth($run, $onlyEmployeeId);

            return;
        }
        $from = $run->period_from->copy();
        $to = $run->period_to->copy();
        $employees = $this->dtr->employees($onlyEmployeeId ? ['employee_id' => $onlyEmployeeId] : [], $from, $to)->get();
        $contracts = EmploymentContract::query()->whereIn('employee_id', $employees->modelKeys())
            ->whereDate('starts_on', '<=', $to)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from))
            ->orderBy('starts_on')->orderBy('id')->get()->groupBy('employee_id')->map->last();
        // Each payroll pays its own payees: consultants (contract status consultant) or the other employees.
        $employees = $employees->filter(fn (Employee $e) => $contracts->has($e->id) && PayrollRun::payeesOf($contracts[$e->id]) === $run->payees)->values();
        $dtr = $this->dtr->build($employees, $from, $to)->keyBy(fn (array $r) => $r['employee']->id);
        $items = PayItem::query()->forRun($run)->whereIn('employee_id', $employees->modelKeys())->get()->groupBy('employee_id');
        $leave = LeaveRequest::query()->with('leaveType')->whereIn('employee_id', $employees->modelKeys())
            ->where('status', LeaveStatus::Approved->value)
            ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)
            ->get()->groupBy('employee_id');
        $overtime = Overtime::query()->whereIn('employee_id', $employees->modelKeys())
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->get()->groupBy('employee_id');
        $existing = $run->lines()->get()->keyBy('employee_id');

        foreach ($employees as $employee) {
            $values = $this->line($run, $employee, $contracts[$employee->id], $dtr[$employee->id]['totals'] ?? [],
                $items->get($employee->id, collect()), $leave->get($employee->id, collect()), $existing->get($employee->id)?->adjustments ?? [],
                (float) $overtime->get($employee->id, collect())->sum('hours'), $dtr[$employee->id]['rows'] ?? collect());
            PayrollLine::query()->updateOrCreate(['payroll_run_id' => $run->id, 'employee_id' => $employee->id], $values);
        }
        $run->lines()->when($onlyEmployeeId, fn ($q) => $q->where('employee_id', $onlyEmployeeId))
            ->whereNotIn('employee_id', $employees->modelKeys())->delete();
    }

    /**
     * @param  array<string, int|float>  $dtr  DtrReportService totals (minutes)
     * @param  Collection<int, PayItem>  $items
     * @param  Collection<int, LeaveRequest>  $leave
     * @param  list<array<string, mixed>>  $adjustments
     * @param  float  $overtimeHours  approved overtime in the period
     * @param  Collection<int, array<string, mixed>>  $dtrRows  DtrReportService day rows of the period
     * @return array<string, mixed>
     */
    private function line(PayrollRun $run, Employee $employee, EmploymentContract $contract, array $dtr, Collection $items, Collection $leave, array $adjustments, float $overtimeHours = 0, ?Collection $dtrRows = null): array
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
        $consultant = $run->isForConsultants();
        if ($consultant) {
            // Consultants: half the monthly salary (daily / hourly rates turned monthly), prorated by working days
            // under contract; no DTR deductions.
            $monthlyRate = match ($basis) {
                PayBasis::Monthly => $rate,
                PayBasis::Daily => $rate * (float) ($general['working_days_per_year'] ?? 261) / 12,
                PayBasis::Hourly => $rate * $hoursPerDay * (float) ($general['working_days_per_year'] ?? 261) / 12,
            };
            $workdays = $this->leave->countDays($from, $to);
            $employed = collect(CarbonPeriod::create($from, $to))
                ->filter(fn (Carbon $d) => $employee->employedOn($d) && $contract->starts_on->lte($d) && ($contract->ends_on === null || $contract->ends_on->gte($d))
                    && $this->leave->countDays($d, $d) > 0)->count();
            $basic = round($monthlyRate / 2 * ($workdays > 0 ? min(1, $employed / $workdays) : 1), 2);
        } elseif ($basis === PayBasis::Monthly) {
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
        // DTR deductions left out for the whole run, or for an employee set to full basic pay.
        $dtrWaived = $consultant ? 'consultant' : (! $run->dtr_deductions ? 'run' : ($employee->no_dtr_deductions ? 'employee' : null));
        if ($dtrWaived) {
            $deductions = [];
        }
        $deductions = collect($deductions)->map(fn ($v) => round($v, 2))->filter(fn ($v) => $v > 0);
        $absence = round(min($basic, (float) $deductions->sum()), 2);

        $earnings = collect($items->where('kind', 'earning')->map(fn (PayItem $i) => ['name' => $i->name, 'amount' => (float) $i->amount, 'taxable' => $i->taxable])->values())
            ->merge(collect($adjustments)->where('kind', 'earning')->map(fn ($i) => ['name' => $i['name'], 'amount' => (float) $i['amount'], 'taxable' => (bool) ($i['taxable'] ?? true)]));
        // Holiday pay (daily-paid): a day's pay for each holiday (Edtr > Set Holidays) on a scheduled workday that wasn't
        // worked or already paid as leave. Monthly-paid are paid holidays in their rate; hourly-paid by hours worked.
        $holidayDays = 0;
        if ($basis === PayBasis::Daily && ! $consultant) {
            $paidLeaveDates = $this->paidLeaveDates($leave, $from, $to);
            $holidayDays = ($dtrRows ?? collect())->filter(fn (array $row) => ($row['workday_holiday'] ?? false) && (int) $row['worked'] === 0
                && ! in_array($row['date']->toDateString(), $paidLeaveDates, true))->count();
            if ($holidayDays > 0) {
                $earnings->push(['name' => 'Holiday pay ('.$holidayDays.' day'.($holidayDays === 1 ? '' : 's').')', 'amount' => round($holidayDays * $dailyRate, 2), 'taxable' => true]);
            }
        }
        // Approved overtime (Payroll > Overtime): hours x hourly rate x the overtime rate, taxable; only when the run pays
        // overtime and the employee has overtime pay on.
        $overtimeRate = (float) ($general['overtime_rate'] ?? config('payroll.overtime_rate', 1.25));
        $overtimeUnpaid = $overtimeHours <= 0 ? null : (! $run->overtime_pay ? 'run' : (! $employee->overtime_pay ? 'employee' : null));
        if ($overtimeHours > 0 && ! $overtimeUnpaid) {
            $earnings->push(['name' => 'Overtime ('.rtrim(rtrim(number_format($overtimeHours, 2), '0'), '.').' h x '.round($overtimeRate * 100, 2).'%)',
                'amount' => round($overtimeHours * $dailyRate / $hoursPerDay * $overtimeRate, 2), 'taxable' => true]);
        }
        $otherDeductions = collect($items->where('kind', 'deduction')->map(fn (PayItem $i) => $this->deduction($i, $run))->filter()->values())
            ->merge(collect($adjustments)->where('kind', 'deduction')->map(fn ($i) => ['name' => $i['name'], 'amount' => (float) $i['amount']]));
        $gross = round($basic - $absence + $earnings->sum('amount'), 2);

        // Contributions on the month's pay: monthly-paid by the rate; others by both cut-offs' basic pay.
        $contributions = $this->contributions->on($run->period_to);
        $split = $general['contributions_on'] === 'split';
        $sss = $philhealth = $pagibig = ['ee' => 0.0, 'er' => 0.0, 'ec' => 0.0];
        $peraa = ['ee' => 0.0, 'er' => 0.0, 'ee_tax_exempt' => false];
        $monthly = null;
        if (! $consultant && ($split || $run->cutoff === 2)) {
            $monthly = $basis === PayBasis::Monthly ? $rate : ($split ? $basic * 2 : $basic + $this->firstCutoffBasic($run, $employee));
        }
        if ($monthly !== null && $monthly >= (float) $general['contributions_min_compensation']) {
            $share = fn (array $c) => $split ? array_map(fn ($v) => round($v / 2, 2), $c) : $c;
            $sss = $share($contributions->sss($monthly));
            $philhealth = $share($contributions->philhealth($monthly)) + ['ec' => 0.0];
            $pagibig = $share($contributions->pagibig($monthly)) + ['ec' => 0.0];
        }
        // PERAA members (a PERAA no. in HR): the whole month's premium on the 1st cut-off, on the basic monthly
        // salary (monthly-paid by the rate; others by the 1st cut-off's basic pay times two).
        if (! $consultant && $run->cutoff === 1 && filled($employee->peraa_no)) {
            $peraa = $contributions->peraa($basis === PayBasis::Monthly ? $rate : $basic * 2);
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
                'dtr_deductions_waived' => $dtrWaived,
                'holiday_days' => $holidayDays,
                'overtime' => ['hours' => $overtimeHours, 'rate' => $overtimeRate, 'unpaid' => $overtimeUnpaid],
                'absences' => $deductions->map(fn ($v, $k) => ['name' => $k, 'amount' => $v])->values()->all(),
                'earnings' => $earnings->values()->all(),
                'deductions' => $otherDeductions->values()->all(),
                'taxable' => $taxable,
            ],
            'adjustments' => $adjustments,
        ];
    }

    /**
     * 13th month lines: for each cut-off of the half (January to May, or June to December), the basic pay earned (basic less late, undertime, absences and
     * leave without pay) from regular payroll; cut-offs with no payroll yet (before the system, or still to come in
     * December) are projected at half the monthly rate for monthly-paid employees, prorated by days employed. Not
     * subject to contributions; tax-exempt up to `thirteenth_month_exempt` a year (the 2nd half gets what the 1st half
     * left), the excess taxed at the employee's semi-monthly bracket. Consultants (latest contract in the half) get theirs
     * from the consultant payroll, with no exemption: a flat `consultant_thirteenth_month_tax` (10%) of the whole amount.
     */
    private function computeThirteenthMonth(PayrollRun $run, ?int $onlyEmployeeId = null): void
    {
        $year = $run->period_year;
        $from = $run->period_from->copy();
        $to = $run->period_to->copy();
        $employees = $this->dtr->employees($onlyEmployeeId ? ['employee_id' => $onlyEmployeeId] : [], $from, $to)->get();
        $contracts = EmploymentContract::query()->whereIn('employee_id', $employees->modelKeys())
            ->whereDate('starts_on', '<=', $to)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from))
            ->orderBy('starts_on')->orderBy('id')->get()->groupBy('employee_id');
        $monthRange = range($from->month, $to->month);
        $regular = PayrollLine::query()->whereIn('employee_id', $employees->modelKeys())
            ->whereHas('run', fn ($q) => $q->where(['type' => 'regular', 'period_year' => $year])->whereIn('period_month', $monthRange))
            ->with('run')->get()->groupBy('employee_id');
        // The year's exemption is shared: the 2nd half gets what the 1st half's 13th month pay left.
        $firstHalf = $run->cutoff === 2 ? PayrollLine::query()->whereIn('employee_id', $employees->modelKeys())
            ->whereHas('run', fn ($q) => $q->where(['type' => 'thirteenth_month', 'period_year' => $year, 'cutoff' => 1]))
            ->pluck('basic', 'employee_id') : collect();
        $existing = $run->lines()->get()->keyBy('employee_id');
        $contributions = $this->contributions->on($to);
        $yearExempt = (float) $contributions->general()['thirteenth_month_exempt'];
        $consultantRate = (float) $contributions->general()['consultant_thirteenth_month_tax'];
        $kept = [];

        foreach ($employees as $employee) {
            $own = $contracts->get($employee->id, collect());
            if ($own->isEmpty()) {
                continue;
            }
            $lines = $regular->get($employee->id, collect())->keyBy(fn (PayrollLine $l) => $l->run->period_month.'-'.$l->run->cutoff);
            $months = [];
            $fromPayroll = $projected = 0.0;
            $projectedCutoffs = 0;
            foreach ($monthRange as $month) {
                $months[$month] = 0.0;
                foreach ([1, 2] as $cutoff) {
                    if ($line = $lines->get("{$month}-{$cutoff}")) {
                        $earned = max(0, (float) $line->basic - (float) $line->absence_deduction);
                        $fromPayroll += $earned;
                    } else {
                        $earned = $this->projectedBasic($employee, $own, self::period($year, $month, $cutoff));
                        $projected += $earned;
                        $projectedCutoffs += $earned > 0 ? 1 : 0;
                    }
                    $months[$month] += $earned;
                }
                $months[$month] = round($months[$month], 2);
            }
            $basicEarned = round($fromPayroll + $projected, 2);
            $amount = round($basicEarned / 12, 2);
            $adjustments = $existing->get($employee->id)?->adjustments ?? [];
            $earnings = collect($adjustments)->where('kind', 'earning')->map(fn ($i) => ['name' => $i['name'], 'amount' => (float) $i['amount'], 'taxable' => (bool) ($i['taxable'] ?? true)])->values();
            $otherDeductions = collect($adjustments)->where('kind', 'deduction')->map(fn ($i) => ['name' => $i['name'], 'amount' => (float) $i['amount']])->values();
            if ($amount <= 0 && $earnings->isEmpty()) {
                continue;
            }

            $contract = $own->last();
            $consultant = $contract->employment_status === EmploymentStatus::Consultant;
            $exempt = $consultant ? 0.0 : round(max(0, $yearExempt - (float) $firstHalf->get($employee->id, 0)), 2);
            $gross = round($amount + $earnings->sum('amount'), 2);
            $taxable = round(max(0, $amount - $exempt) + $earnings->where('taxable', true)->sum('amount'), 2);
            if ($consultant) {
                $tax = round($taxable * $consultantRate, 2);
            } else {
                $regularTaxable = (float) ($lines->sortBy(fn (PayrollLine $l) => $l->run->period_month * 10 + $l->run->cutoff)->last()?->details['taxable'] ?? 0);
                $tax = $taxable > 0 ? round($contributions->withholdingTax($regularTaxable + $taxable) - $contributions->withholdingTax($regularTaxable), 2) : 0.0;
            }
            $other = round((float) $otherDeductions->sum('amount'), 2);

            PayrollLine::query()->updateOrCreate(['payroll_run_id' => $run->id, 'employee_id' => $employee->id], [
                'pay_basis' => $contract->pay_basis->value, 'rate' => (float) $contract->rate,
                'basic' => $amount, 'absence_deduction' => 0, 'earnings' => round((float) $earnings->sum('amount'), 2), 'gross' => $gross,
                'sss_ee' => 0, 'sss_er' => 0, 'sss_ec' => 0, 'philhealth_ee' => 0, 'philhealth_er' => 0, 'pagibig_ee' => 0, 'pagibig_er' => 0,
                'peraa_ee' => 0, 'peraa_er' => 0,
                'withholding_tax' => $tax, 'other_deductions' => $other, 'net' => round($gross - $tax - $other, 2),
                'details' => [
                    'thirteenth_month' => [
                        'basic_earned' => $basicEarned, 'from_payroll' => round($fromPayroll, 2), 'projected' => round($projected, 2),
                        'payroll_cutoffs' => $lines->count(), 'projected_cutoffs' => $projectedCutoffs, 'months' => $months, 'exempt' => $exempt,
                        ...($consultant ? ['consultant' => true, 'tax_rate' => $consultantRate] : []),
                    ],
                    'earnings' => $earnings->all(),
                    'deductions' => $otherDeductions->all(),
                    'taxable' => $taxable,
                ],
                'adjustments' => $adjustments,
            ]);
            $kept[] = $employee->id;
        }
        if (! $onlyEmployeeId) {
            $run->lines()->whereNotIn('employee_id', $kept)->delete();
        }
    }

    /**
     * Basic pay a monthly-paid employee would earn in a cut-off with no payroll: half the monthly rate of the contract
     * in effect, prorated by working days employed. Daily and hourly pay can't be projected (0).
     *
     * @param  Collection<int, EmploymentContract>  $contracts
     * @param  array{from: Carbon, to: Carbon, pay_date: Carbon}  $period
     */
    private function projectedBasic(Employee $employee, Collection $contracts, array $period): float
    {
        $contract = $contracts->filter(fn (EmploymentContract $c) => $c->starts_on->lte($period['to']) && ($c->ends_on === null || $c->ends_on->gte($period['from'])))->last();
        if (! $contract || $contract->pay_basis !== PayBasis::Monthly) {
            return 0.0;
        }
        $workdays = $this->leave->countDays($period['from'], $period['to']);
        $employed = collect(CarbonPeriod::create($period['from'], $period['to']))
            ->filter(fn (Carbon $d) => $employee->employedOn($d) && $contract->starts_on->lte($d) && ($contract->ends_on === null || $contract->ends_on->gte($d))
                && $this->leave->countDays($d, $d) > 0)->count();

        return round((float) $contract->rate / 2 * ($workdays > 0 ? min(1, $employed / $workdays) : 1), 2);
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

    /**
     * Workdays in the period covered by approved paid leave (already paid as leave days).
     *
     * @param  Collection<int, LeaveRequest>  $leave
     * @return list<string>
     */
    private function paidLeaveDates(Collection $leave, Carbon $from, Carbon $to): array
    {
        $dates = [];
        foreach ($leave->filter(fn (LeaveRequest $r) => $r->leaveType?->is_paid !== false) as $request) {
            foreach (CarbonPeriod::create($request->starts_on->max($from), $request->ends_on->min($to)) as $day) {
                $dates[] = $day->toDateString();
            }
        }

        return $dates;
    }

    private function firstCutoffBasic(PayrollRun $run, Employee $employee): float
    {
        return (float) PayrollLine::query()->where('employee_id', $employee->id)
            ->whereHas('run', fn ($q) => $q->where(['type' => 'regular', 'period_year' => $run->period_year, 'period_month' => $run->period_month, 'cutoff' => 1]))
            ->value('basic');
    }
}
