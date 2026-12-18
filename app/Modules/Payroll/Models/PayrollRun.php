<?php

namespace App\Modules\Payroll\Models;

use App\Models\User;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\EmploymentContract;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A payroll: regular (semi-monthly, one per month and cut-off: 1st 1st-15th, 2nd 16th-end) or 13th month pay (two a
 * year: cut-off 1 is the 1st half, January to May; cut-off 2 the 2nd half, June to December). Draft until posted.
 * A regular payroll is for employees or for consultants (`payees`; contracts with status consultant), one of each per
 * cut-off: consultants get their salary without DTR deductions or contributions, less tax and their Pay Items.
 */
class PayrollRun extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    public const TYPES = ['regular' => 'Regular', 'thirteenth_month' => '13th month pay'];

    public const PAYEES = ['employees' => 'Employees', 'consultants' => 'Consultants'];

    /** 13th month pay is paid in two halves; a 13th month run's cut-off is its half. */
    public const THIRTEENTH_MONTH_HALVES = [
        1 => ['from' => 1, 'to' => 5, 'label' => '1st half (Jan-May)'],
        2 => ['from' => 6, 'to' => 12, 'label' => '2nd half (Jun-Dec)'],
    ];

    /** Default pay date of a half: end of May for the 1st, December 24 (the legal deadline) for the 2nd. */
    public static function thirteenthMonthPayDate(int $year, int $half): string
    {
        return $half === 1 ? "{$year}-05-31" : "{$year}-12-24";
    }

    protected $attributes = ['type' => 'regular', 'payees' => 'employees', 'dtr_deductions' => true, 'overtime_pay' => true];

    protected $fillable = ['type', 'payees', 'period_year', 'period_month', 'cutoff', 'dtr_deductions', 'overtime_pay', 'period_from', 'period_to', 'pay_date', 'status', 'remarks',
        'generated_by', 'posted_at', 'posted_by', 'journal_entry_id'];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer', 'period_month' => 'integer', 'cutoff' => 'integer', 'dtr_deductions' => 'boolean', 'overtime_pay' => 'boolean',
            'period_from' => 'date', 'period_to' => 'date', 'pay_date' => 'date', 'posted_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isThirteenthMonth(): bool
    {
        return $this->type === 'thirteenth_month';
    }

    public function isForConsultants(): bool
    {
        return $this->payees === 'consultants';
    }

    /** The payees of an employee's regular payroll: consultants when the contract in force is a consultant's. */
    public static function payeesOf(?EmploymentContract $contract): string
    {
        return $contract?->employment_status === EmploymentStatus::Consultant ? 'consultants' : 'employees';
    }

    /** The employee's regular payroll of a cut-off (the employees' or the consultants'), if generated. */
    public static function regularFor(Employee $employee, int $year, int $month, int $cutoff): ?self
    {
        $runs = self::query()->where(['type' => 'regular', 'period_year' => $year, 'period_month' => $month, 'cutoff' => $cutoff])->get();
        if ($runs->count() <= 1) {
            return $runs->first();
        }
        $to = $runs->first()->period_to;
        $contract = $employee->contracts()->whereDate('starts_on', '<=', $to)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $runs->first()->period_from))
            ->orderBy('starts_on')->orderBy('id')->get()->last();

        return $runs->firstWhere('payees', self::payeesOf($contract));
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    /** "December 2026, 2nd cut-off (Dec 16-31)" or "13th month pay 2026, 2nd half (Jun-Dec)" */
    protected function label(): Attribute
    {
        return Attribute::get(fn () => $this->isThirteenthMonth() ? "13th month pay {$this->period_year}, ".(self::THIRTEENTH_MONTH_HALVES[$this->cutoff]['label'] ?? '') : $this->period_from?->format('F Y').', '.($this->cutoff === 1 ? '1st' : '2nd').' cut-off ('
            .$this->period_from?->format('M j').'-'.$this->period_to?->format('j').')'.($this->isForConsultants() ? ', consultants' : ''));
    }
}
