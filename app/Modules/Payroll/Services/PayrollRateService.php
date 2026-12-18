<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Payroll\Models\PayrollRate;
use App\Modules\Payroll\Models\PayrollRun;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Payroll Setup rates: the SSS, PhilHealth, Pag-IBIG, withholding tax and general settings in effect on a date (the
 * latest version starting on or before it; config/payroll.php when there is none). Saving makes a new version from a
 * date, so payroll of earlier periods keeps its rates.
 */
class PayrollRateService
{
    /** @var array<string, Collection<int, PayrollRate>> versions per kind, newest first, per request */
    private array $versions = [];

    /** @return array<string, mixed> settings of the kind in effect on the date */
    public function get(string $kind, CarbonInterface|string|null $date = null): array
    {
        $date = Carbon::parse($date ?? today())->toDateString();
        $version = $this->versions($kind)->first(fn (PayrollRate $r) => $r->effective_from->toDateString() <= $date);

        // Settings added later (e.g. the overtime rate) fall back to the config default on older versions.
        return $version ? $version->settings + $this->fromConfig($kind) : $this->fromConfig($kind);
    }

    /** @return Collection<int, PayrollRate> newest first */
    public function versions(string $kind): Collection
    {
        return $this->versions[$kind] ??= PayrollRate::query()->with('creator')->where('kind', $kind)
            ->orderByDesc('effective_from')->orderByDesc('id')->get();
    }

    public function current(string $kind): ?PayrollRate
    {
        return $this->versions($kind)->first(fn (PayrollRate $r) => $r->effective_from->lte(today()));
    }

    /**
     * New rates of a kind from a date (replaces the version already starting that day).
     *
     * @param  array<string, mixed>  $settings  as stored: rates as fractions (0.05 = 5%)
     *
     * @throws ValidationException
     */
    public function save(string $kind, string $effectiveFrom, array $settings, ?string $remarks = null, ?User $by = null): PayrollRate
    {
        abort_unless(array_key_exists($kind, PayrollRate::KINDS), 404);
        $settings = $this->validated($kind, $settings);
        $from = Carbon::parse($effectiveFrom)->toDateString();
        if ($kind !== 'loans' && $this->usedByPostedPayroll($from)) {
            throw ValidationException::withMessages(['effective_from' => 'A posted payroll already covers '.Carbon::parse($from)->format('M j, Y').'; choose a later date, or reopen that payroll first.']);
        }

        $rate = PayrollRate::query()->updateOrCreate(
            ['kind' => $kind, 'effective_from' => $from],
            ['settings' => $settings, 'remarks' => filled($remarks) ? trim($remarks) : null, 'created_by' => ($by ?? auth()->user())?->id],
        );
        unset($this->versions[$kind]);

        return $rate;
    }

    /** Removes a version not yet used by a posted payroll (its period starts on or after the version's date). */
    public function delete(PayrollRate $rate): void
    {
        if ($rate->kind !== 'loans' && $this->usedByPostedPayroll($rate->effective_from->toDateString())) {
            throw ValidationException::withMessages(['rate' => 'Posted payroll used these rates; they can\'t be removed.']);
        }
        if ($this->versions($rate->kind)->count() <= 1) {
            throw ValidationException::withMessages(['rate' => 'Keep at least one version of each table.']);
        }
        $rate->delete();
        unset($this->versions[$rate->kind]);
    }

    private function usedByPostedPayroll(string $from): bool
    {
        return PayrollRun::query()->where('status', 'posted')->whereDate('period_to', '>=', $from)->exists();
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validated(string $kind, array $s): array
    {
        $num = fn (string $key) => is_numeric($s[$key] ?? null) ? round((float) $s[$key], 6) : null;
        $errors = [];
        $rate = function (string $key, string $label) use ($num, &$errors) {
            $v = $num($key);
            if ($v === null || $v < 0 || $v > 1) {
                $errors[$key] = "{$label} must be between 0% and 100%.";
            }

            return $v;
        };
        $amount = function (string $key, string $label, float $min = 0) use ($num, &$errors) {
            $v = $num($key);
            if ($v === null || $v < $min) {
                $errors[$key] = "Enter the {$label}.";
            }

            return $v;
        };

        $out = match ($kind) {
            'sss' => [
                'msc_min' => $amount('msc_min', 'minimum salary credit', 1), 'msc_max' => $amount('msc_max', 'maximum salary credit', 1),
                'msc_step' => $amount('msc_step', 'salary credit step', 1), 'ee_rate' => $rate('ee_rate', 'Employee share'),
                'er_rate' => $rate('er_rate', 'Employer share'), 'ec_low' => $amount('ec_low', 'EC below the threshold'),
                'ec_high' => $amount('ec_high', 'EC from the threshold'), 'ec_threshold' => $amount('ec_threshold', 'EC threshold'),
            ],
            'philhealth' => ['rate' => $rate('rate', 'Premium rate'), 'floor' => $amount('floor', 'salary floor'), 'ceiling' => $amount('ceiling', 'salary ceiling', 1)],
            'pagibig' => [
                'max_salary' => $amount('max_salary', 'maximum fund salary', 1), 'ee_rate' => $rate('ee_rate', 'Employee share'),
                'ee_rate_low' => $rate('ee_rate_low', 'Employee share (low pay)'), 'low_threshold' => $amount('low_threshold', 'low-pay threshold'),
                'er_rate' => $rate('er_rate', 'Employer share'),
            ],
            'peraa' => [
                'enabled' => (bool) ($s['enabled'] ?? false), 'er_rate' => $rate('er_rate', 'School share'),
                'ee_rate' => $rate('ee_rate', 'Employee share'), 'ee_tax_exempt' => (bool) ($s['ee_tax_exempt'] ?? false),
            ],
            'tax' => ['brackets' => $this->brackets($s['brackets'] ?? [], $errors)],
            'general' => [
                'contributions_on' => in_array($s['contributions_on'] ?? null, ['second', 'split'], true) ? $s['contributions_on'] : ($errors['contributions_on'] = 'Choose when contributions are deducted.'),
                'contributions_min_compensation' => $amount('contributions_min_compensation', 'minimum monthly pay for contributions'),
                'working_days_per_year' => $amount('working_days_per_year', 'working days per year', 1),
                'hours_per_day' => $amount('hours_per_day', 'hours per day', 1),
                'thirteenth_month_exempt' => $amount('thirteenth_month_exempt', 'tax-exempt 13th month pay and benefits'),
                'overtime_rate' => (($v = $num('overtime_rate')) === null || $v < 1 || $v > 5)
                    ? ($errors['overtime_rate'] = 'The overtime rate must be between 100% and 500%.') : $v,
                'consultant_thirteenth_month_tax' => $rate('consultant_thirteenth_month_tax', 'Consultants\' 13th month tax'),
            ],
            'loans' => ['enabled' => (bool) ($s['enabled'] ?? false), 'min_net_rate' => $rate('min_net_rate', 'Minimum net pay')],
        };
        if ($kind === 'sss' && ! isset($errors['msc_max']) && $out['msc_max'] <= $out['msc_min']) {
            $errors['msc_max'] = 'The maximum salary credit must be above the minimum.';
        }
        if ($kind === 'peraa' && $out['enabled'] && ! isset($errors['er_rate']) && $out['er_rate'] < 0.04) {
            $errors['er_rate'] = 'PERAA requires a school share of at least 4% of the basic monthly salary.';
        }
        if ($kind === 'philhealth' && ! isset($errors['ceiling']) && $out['ceiling'] < $out['floor']) {
            $errors['ceiling'] = 'The ceiling must not be below the floor.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, string>  $errors
     * @return list<array{over: float, base: float, rate: float}>
     */
    private function brackets(array $rows, array &$errors): array
    {
        $brackets = collect($rows)->map(fn ($r) => [
            'over' => is_numeric($r['over'] ?? null) ? round((float) $r['over'], 2) : null,
            'base' => is_numeric($r['base'] ?? null) ? round((float) $r['base'], 2) : null,
            'rate' => is_numeric($r['rate'] ?? null) ? round((float) $r['rate'], 6) : null,
        ])->sortBy('over')->values();
        if ($brackets->isEmpty() || $brackets->contains(fn ($b) => in_array(null, $b, true) || $b['over'] < 0 || $b['base'] < 0 || $b['rate'] < 0 || $b['rate'] > 1)) {
            $errors['brackets'] = 'Each bracket needs the amount it starts over, the fixed tax and a rate between 0% and 100%.';
        } elseif ($brackets->first()['over'] != 0) {
            $errors['brackets'] = 'The first bracket starts over 0.';
        } elseif ($brackets->pluck('over')->duplicates()->isNotEmpty()) {
            $errors['brackets'] = 'Two brackets start at the same amount.';
        }

        return $brackets->all();
    }

    /** @return array<string, mixed> */
    private function fromConfig(string $kind): array
    {
        $config = config('payroll');

        return match ($kind) {
            'tax' => ['brackets' => array_map(fn (array $r) => ['over' => $r[0], 'base' => $r[1], 'rate' => $r[2]], $config['tax_semi_monthly'])],
            'general' => ['contributions_on' => $config['contributions_on'], 'contributions_min_compensation' => $config['contributions_min_compensation'] ?? 0,
                'working_days_per_year' => $config['working_days_per_year'], 'hours_per_day' => $config['hours_per_day'],
                'thirteenth_month_exempt' => $config['thirteenth_month_exempt'], 'overtime_rate' => $config['overtime_rate'] ?? 1.25,
                'consultant_thirteenth_month_tax' => $config['consultant_thirteenth_month_tax'] ?? 0.10],
            default => $config[$kind],
        };
    }

    /**
     * The SSS contribution table the settings give: each compensation range with its MSC and shares.
     *
     * @param  array<string, mixed>  $sss
     * @return list<array{from: ?float, to: ?float, msc: float, ee: float, er: float, ec: float, total: float}>
     */
    public static function sssTable(array $sss): array
    {
        $rows = [];
        $step = (float) $sss['msc_step'];
        for ($msc = (float) $sss['msc_min']; $msc <= (float) $sss['msc_max'] + 0.001; $msc += $step) {
            $ee = round($msc * $sss['ee_rate'], 2);
            $er = round($msc * $sss['er_rate'], 2);
            $ec = (float) ($msc < $sss['ec_threshold'] ? $sss['ec_low'] : $sss['ec_high']);
            $rows[] = [
                'from' => $msc == $sss['msc_min'] ? null : $msc - $step / 2,
                'to' => $msc + $step / 2 > $sss['msc_max'] ? null : $msc + $step / 2 - 0.01,
                'msc' => $msc, 'ee' => $ee, 'er' => $er, 'ec' => $ec, 'total' => round($ee + $er + $ec, 2),
            ];
        }

        return $rows;
    }
}
