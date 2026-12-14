<?php

namespace App\Modules\Payroll\Services;

use App\Models\User;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Models\Audit;

/**
 * Bank payroll file of a posted run (generic layout, docs/modules/payroll.md): one credit per employee with a payroll
 * bank account no. (HR) and net pay above zero; the others are listed to be paid by cash or cheque.
 */
class BankFileService
{
    /**
     * @return array{credits: Collection<int, array{account_no: string, employee_no: string, last_name: string, first_name: string, middle_name: string, amount: float}>, excluded: Collection<int, array{employee_no: string, name: string, amount: float, reason: string}>, total: float}
     */
    public function build(PayrollRun $run): array
    {
        $lines = $run->lines()->with('employee')->get()
            ->sortBy(fn (PayrollLine $l) => [mb_strtoupper($l->employee->last_name), mb_strtoupper($l->employee->first_name)])->values();
        $credits = collect();
        $excluded = collect();
        foreach ($lines as $line) {
            $employee = $line->employee;
            $account = self::accountNo($employee->bank_account_no);
            $amount = round((float) $line->net, 2);
            if ($amount <= 0 || $account === '') {
                $excluded->push(['employee_no' => (string) $employee->employee_no, 'name' => $employee->full_name, 'amount' => $amount,
                    'reason' => $amount <= 0 ? 'No net pay' : 'No payroll bank account no. in HR']);

                continue;
            }
            $credits->push([
                'account_no' => $account, 'employee_no' => (string) $employee->employee_no,
                'last_name' => (string) $employee->last_name, 'first_name' => (string) $employee->first_name,
                'middle_name' => (string) $employee->middle_name, 'amount' => $amount,
            ]);
        }

        return ['credits' => $credits, 'excluded' => $excluded, 'total' => round((float) $credits->sum('amount'), 2)];
    }

    /** Account no. as the bank expects it: no spaces or dashes, leading zeros kept. */
    public static function accountNo(?string $value): string
    {
        return preg_replace('/[\s\-]+/', '', trim((string) $value)) ?? '';
    }

    /** The export is logged (account numbers leave the system). */
    public function logExport(PayrollRun $run, string $format, array $file, ?User $by = null): void
    {
        if (! config('audit.enabled')) {
            return;
        }
        $by ??= auth()->user();
        Audit::query()->create([
            'user_id' => $by?->getKey(), 'user_type' => $by?->getMorphClass(),
            'auditable_id' => $run->getKey(), 'auditable_type' => $run->getMorphClass(),
            'event' => 'bank_file_exported',
            'new_values' => ['format' => $format, 'credits' => $file['credits']->count(), 'total' => $file['total'], 'excluded' => $file['excluded']->count()],
        ]);
    }
}
