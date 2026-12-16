<?php

namespace App\Modules\Payroll\Services;

use App\Modules\HR\Enums\PayBasis;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Models\PayItem;
use App\Modules\Payroll\Models\PayrollLine;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Loan cap (Payroll Setup > Loan cap): a new or bigger loan is allowed only if the employee's net pay a month after all
 * their deductions, the loan included, stays at least the set percent of the monthly salary.
 *
 * Net pay a month before Pay Items deductions comes from the employee's latest month of regular payroll (drafts
 * included): both cut-offs' net plus the Pay Items deductions in them (one cut-off only: twice it). With no payroll
 * yet, the monthly salary is used. The Pay Items deductions a month (the loan, the other deductions not ended and loans
 * not paid) are then taken off.
 */
class LoanCapService
{
    public function __construct(private PayrollRateService $rates) {}

    /**
     * @param  array<string, mixed>  $data  the pay item's form data
     * @param  PayItem|null  $item  the item being edited
     *
     * @throws ValidationException when the loan would leave the employee under the cap
     */
    public function check(array $data, ?PayItem $item = null): void
    {
        $settings = $this->rates->get('loans');
        $isLoan = ($data['kind'] ?? null) === 'deduction' && is_numeric($data['loan_amount'] ?? null) && (float) $data['loan_amount'] > 0;
        if (! $settings['enabled'] || ! $isLoan || ! is_numeric($data['amount'] ?? null)) {
            return;
        }
        $monthly = $this->monthlyAmount((float) $data['amount'], (string) ($data['cutoff'] ?? 'both'));
        if ($item?->isLoan() && $monthly <= $this->monthlyAmount((float) $item->amount, $item->cutoff)) {
            return; // not bigger than before
        }

        $employee = Employee::query()->with('currentContract')->find($data['employee_id'] ?? null);
        if (! $employee) {
            return;
        }
        $result = $this->compute($employee, $monthly, $item?->id);
        if ($result === null || $result['net_after'] >= $result['floor']) {
            return;
        }

        $perCutoff = max(0, floor(($result['net_after'] + $monthly - $result['floor']) / (($data['cutoff'] ?? 'both') === 'both' ? 2 : 1) * 100) / 100);
        throw ValidationException::withMessages(['amount' => sprintf(
            '%s\'s net pay after this loan would be ₱%s a month, under the ₱%s minimum (%s%% of the ₱%s monthly salary). Lower the amount per cut-off to ₱%s or less, or lengthen the term.',
            $employee->full_name, number_format($result['net_after'], 2), number_format($result['floor'], 2),
            rtrim(rtrim(number_format($settings['min_net_rate'] * 100, 2), '0'), '.'), number_format($result['salary'], 2), number_format($perCutoff, 2),
        )]);
    }

    /**
     * @return array{salary: float, floor: float, net_before_items: float, deductions: float, net_after: float, basis: string}|null null without a contract
     */
    public function compute(Employee $employee, float $newMonthly, ?int $exceptItemId = null): ?array
    {
        $contract = $employee->currentContract;
        if (! $contract) {
            return null;
        }
        $general = $this->rates->get('general');
        $salary = round(match ($contract->pay_basis) {
            PayBasis::Monthly => (float) $contract->rate,
            PayBasis::Daily => (float) $contract->rate * $general['working_days_per_year'] / 12,
            PayBasis::Hourly => (float) $contract->rate * $general['hours_per_day'] * $general['working_days_per_year'] / 12,
        }, 2);

        [$netBeforeItems, $basis] = $this->netBeforeItems($employee, $salary);
        $deductions = PayItem::query()->where('employee_id', $employee->id)->where('kind', 'deduction')
            ->when($exceptItemId, fn ($q) => $q->whereKeyNot($exceptItemId))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
            ->get()->reject(fn (PayItem $i) => $i->isLoan() && $i->balance() <= 0)
            ->sum(fn (PayItem $i) => $this->monthlyAmount((float) $i->amount, $i->cutoff));
        $deductions = round($deductions + $newMonthly, 2);

        return [
            'salary' => $salary,
            'floor' => round($salary * (float) $this->rates->get('loans')['min_net_rate'], 2),
            'net_before_items' => $netBeforeItems,
            'deductions' => $deductions,
            'net_after' => round($netBeforeItems - $deductions, 2),
            'basis' => $basis,
        ];
    }

    /** @return array{0: float, 1: string} net pay a month before Pay Items deductions, and where it came from */
    private function netBeforeItems(Employee $employee, float $salary): array
    {
        /** @var Collection<string, Collection<int, PayrollLine>> $months */
        $months = PayrollLine::query()->where('employee_id', $employee->id)
            ->whereHas('run', fn ($q) => $q->where('type', 'regular'))->with('run')->get()
            ->groupBy(fn (PayrollLine $l) => sprintf('%04d-%02d', $l->run->period_year, $l->run->period_month))
            ->sortKeysDesc();
        $month = $months->first(fn (Collection $lines) => $lines->count() >= 2) ?? $months->first();
        if (! $month) {
            return [$salary, 'monthly salary (no payroll yet)'];
        }
        $net = $month->sum(fn (PayrollLine $l) => (float) $l->net
            + collect($l->details['deductions'] ?? [])->whereNotNull('pay_item_id')->sum('amount'));
        $run = $month->first()->run;

        return [round($month->count() >= 2 ? $net : $net * 2, 2), 'payroll of '.date('F Y', mktime(0, 0, 0, $run->period_month, 1, $run->period_year))];
    }

    private function monthlyAmount(float $amount, string $cutoff): float
    {
        return $cutoff === 'both' ? $amount * 2 : $amount;
    }
}
