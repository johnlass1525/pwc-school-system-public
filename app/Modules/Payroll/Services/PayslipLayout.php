<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use Illuminate\Support\Collection;

/**
 * Payslip printout: the items of a payslip (only those with an amount) and how payslips go on paper: two side by side,
 * two rows a page (4 a page) when both payslips of each row are short enough for half a page, else one row a page.
 */
class PayslipLayout
{
    /** Most item lines (earnings + deductions) a payslip may have to fit in half a page. */
    public const HALF_PAGE_ITEMS = 12;

    /**
     * @return array{earnings: list<array{0: string, 1: float}>, deductions: list<array{0: string, 1: float}>}
     */
    public function items(PayrollLine $line, PayrollRun $run): array
    {
        $details = $line->details ?? [];
        $absence = fn (string $name) => match (true) {
            $name === 'Late' => 'Tardiness',
            $name === 'Absences (AWOL)' => 'Absences',
            str_starts_with($name, 'Leave without pay') => 'Leave Without Pay'.substr($name, strlen('Leave without pay')),
            default => $name,
        };
        $nonZero = fn (array $row) => round($row[1], 2) != 0;

        $earnings = collect([[$run->isThirteenthMonth() ? '13th Month Pay' : 'Basic Pay', (float) $line->basic]])
            ->merge(collect($details['absences'] ?? [])->map(fn (array $a) => [$absence($a['name']), -1 * (float) $a['amount']]))
            ->merge(collect($details['earnings'] ?? [])->map(fn (array $a) => [$a['name'], (float) $a['amount']]))
            ->filter($nonZero)->values()->all();
        $deductions = collect([
            ['SSS/EC Premiums', (float) $line->sss_ee],
            ['PhilHealth Premiums', (float) $line->philhealth_ee],
            ['HDMF Premiums', (float) $line->pagibig_ee],
            ['PERAA', (float) $line->peraa_ee],
            ['W/ Tax', (float) $line->withholding_tax],
        ])->merge(collect($details['deductions'] ?? [])->map(fn (array $a) => [$a['name'], (float) $a['amount']]))
            ->filter($nonZero)->values()->all();

        return ['earnings' => $earnings, 'deductions' => $deductions];
    }

    /**
     * Pages of rows of up to two payslips: a page holds two short rows (4 payslips) or one tall row (2 payslips).
     *
     * @param  Collection<int, PayrollLine>  $lines
     * @return list<list<array{short: bool, lines: list<PayrollLine>}>>
     */
    public function pages(Collection $lines, PayrollRun $run): array
    {
        $rows = $lines->values()->chunk(2)->map(fn (Collection $pair) => [
            'short' => $pair->every(fn (PayrollLine $line) => $this->itemCount($line, $run) <= self::HALF_PAGE_ITEMS),
            'lines' => $pair->values()->all(),
        ]);

        $pages = [];
        $page = [];
        foreach ($rows as $row) {
            if ($page && (! $row['short'] || ! $page[0]['short'] || count($page) === 2)) {
                $pages[] = $page;
                $page = [];
            }
            $page[] = $row;
        }
        if ($page) {
            $pages[] = $page;
        }

        return $pages;
    }

    private function itemCount(PayrollLine $line, PayrollRun $run): int
    {
        $items = $this->items($line, $run);

        return count($items['earnings']) + count($items['deductions']);
    }
}
