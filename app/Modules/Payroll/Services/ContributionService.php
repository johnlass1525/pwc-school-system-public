<?php

namespace App\Modules\Payroll\Services;

/**
 * Government contributions and withholding tax (Philippines), from config/payroll.php. Contributions are monthly
 * amounts on the month's compensation; the withholding tax is per semi-monthly cut-off.
 */
class ContributionService
{
    /** @return array{msc: float, ee: float, er: float, ec: float} SSS of a month's compensation */
    public function sss(float $monthly): array
    {
        $c = config('payroll.sss');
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
        $c = config('payroll.philhealth');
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
        $c = config('payroll.pagibig');
        if ($monthly <= 0) {
            return ['base' => 0.0, 'ee' => 0.0, 'er' => 0.0];
        }
        $base = min($c['max_salary'], $monthly);
        $eeRate = $monthly <= $c['low_threshold'] ? $c['ee_rate_low'] : $c['ee_rate'];

        return ['base' => (float) $base, 'ee' => round($base * $eeRate, 2), 'er' => round($base * $c['er_rate'], 2)];
    }

    /** Withholding tax of a semi-monthly cut-off's taxable compensation (BIR table). */
    public function withholdingTax(float $taxable): float
    {
        $tax = 0.0;
        foreach (config('payroll.tax_semi_monthly') as [$over, $base, $rate]) {
            if ($taxable > $over) {
                $tax = $base + ($taxable - $over) * $rate;
            }
        }

        return round(max(0, $tax), 2);
    }
}
