<?php

namespace App\Modules\Payroll\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * Government contributions and withholding tax (Philippines), with the Payroll Setup rates in effect on a date
 * (`on()`; today by default). Contributions are monthly amounts on the month's compensation; the withholding tax is
 * per semi-monthly cut-off.
 */
class ContributionService
{
    private ?string $date = null;

    public function __construct(private PayrollRateService $rates) {}

    /** The same service with the rates in effect on the date (a payroll's period end). */
    public function on(CarbonInterface|string $date): static
    {
        $copy = clone $this;
        $copy->date = Carbon::parse($date)->toDateString();

        return $copy;
    }

    /** @return array<string, mixed> */
    private function rates(string $kind): array
    {
        return $this->rates->get($kind, $this->date);
    }

    /** @return array{msc: float, ee: float, er: float, ec: float} SSS of a month's compensation */
    public function sss(float $monthly): array
    {
        $c = $this->rates('sss');
        if ($monthly <= 0) {
            return ['msc' => 0.0, 'ee' => 0.0, 'er' => 0.0, 'ec' => 0.0];
        }
        $msc = (float) min($c['msc_max'], max($c['msc_min'], round($monthly / $c['msc_step']) * $c['msc_step']));

        return [
            'msc' => $msc,
            'ee' => round($msc * $c['ee_rate'], 2),
            'er' => round($msc * $c['er_rate'], 2),
            'ec' => (float) ($msc < $c['ec_threshold'] ? $c['ec_low'] : $c['ec_high']),
        ];
    }

    /** @return array{base: float, ee: float, er: float} PhilHealth of a month's basic salary (shared equally) */
    public function philhealth(float $monthly): array
    {
        $c = $this->rates('philhealth');
        if ($monthly <= 0) {
            return ['base' => 0.0, 'ee' => 0.0, 'er' => 0.0];
        }
        $base = min($c['ceiling'], max($c['floor'], $monthly));
        $premium = round($base * $c['rate'], 2);
        $ee = round($premium / 2, 2);

        return ['base' => (float) $base, 'ee' => $ee, 'er' => round($premium - $ee, 2)];
    }

    /** @return array{base: float, ee: float, er: float} Pag-IBIG of a month's compensation */
    public function pagibig(float $monthly): array
    {
        $c = $this->rates('pagibig');
        if ($monthly <= 0) {
            return ['base' => 0.0, 'ee' => 0.0, 'er' => 0.0];
        }
        $base = min($c['max_salary'], $monthly);
        $eeRate = $monthly <= $c['low_threshold'] ? $c['ee_rate_low'] : $c['ee_rate'];

        return ['base' => (float) $base, 'ee' => round($base * $eeRate, 2), 'er' => round($base * $c['er_rate'], 2)];
    }

    /** @return array{contributions_on: string, contributions_min_compensation: float, working_days_per_year?: float, hours_per_day?: float, thirteenth_month_exempt: float, overtime_rate: float} */
    public function general(): array
    {
        return $this->rates('general') + ['thirteenth_month_exempt' => (float) config('payroll.thirteenth_month_exempt', 90000),
            'overtime_rate' => (float) config('payroll.overtime_rate', 1.25)];
    }

    /**
     * PERAA premiums of a member on the basic monthly salary; zero when PERAA is off.
     *
     * @return array{ee: float, er: float, ee_tax_exempt: bool}
     */
    public function peraa(float $basicMonthly): array
    {
        $c = $this->rates('peraa');
        if (! ($c['enabled'] ?? false)) {
            return ['ee' => 0.0, 'er' => 0.0, 'ee_tax_exempt' => false];
        }

        return ['ee' => round($basicMonthly * (float) $c['ee_rate'], 2), 'er' => round($basicMonthly * (float) $c['er_rate'], 2), 'ee_tax_exempt' => (bool) ($c['ee_tax_exempt'] ?? false)];
    }

    /** Withholding tax of a semi-monthly cut-off's taxable compensation (BIR table). */
    public function withholdingTax(float $taxable): float
    {
        $tax = 0.0;
        foreach (collect($this->rates('tax')['brackets'])->sortBy('over') as $bracket) {
            if ($taxable > $bracket['over']) {
                $tax = $bracket['base'] + ($taxable - $bracket['over']) * $bracket['rate'];
            }
        }

        return round(max(0, $tax), 2);
    }
}
