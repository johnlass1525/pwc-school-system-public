<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use App\Modules\HR\Enums\CivilStatus;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Policies\EmployeePolicy;
use App\Modules\Students\Enums\Sex;
use Database\Factories\HR\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(EmployeePolicy::class)]
class Employee extends Model implements AuditableContract
{
    use Auditable, HasFactory, SoftDeletes;

    /** employee_no is issued by EmployeeService. */
    protected $fillable = [
        'biometric_id', 'user_id', 'last_name', 'first_name', 'middle_name', 'suffix', 'birthdate', 'sex',
        'civil_status', 'address', 'contact_no', 'email', 'photo_path', 'department_id', 'position_id',
        'employment_status', 'date_hired', 'date_separated', 'tin', 'sss_no', 'philhealth_no', 'pagibig_no',
        'bank_account_no', 'emergency_contact_name', 'emergency_contact_no', 'max_load_units',
    ];

    /** Government/bank numbers are encrypted at rest; keep them out of the audit log too. */
    protected $auditExclude = ['tin', 'sss_no', 'philhealth_no', 'pagibig_no', 'bank_account_no'];

    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
            'max_load_units' => 'decimal:1',
            'date_hired' => 'date',
            'date_separated' => 'date',
            'sex' => Sex::class,
            'civil_status' => CivilStatus::class,
            'employment_status' => EmploymentStatus::class,
            'tin' => 'encrypted',
            'sss_no' => 'encrypted',
            'philhealth_no' => 'encrypted',
            'pagibig_no' => 'encrypted',
            'bank_account_no' => 'encrypted',
        ];
    }

    protected static function newFactory(): EmployeeFactory
    {
        return EmployeeFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(EmploymentContract::class);
    }

    /** Subjects this faculty member can teach (Registrar > Subjects faculty can teach). */
    public function teachableSubjects(): BelongsToMany
    {
        return $this->belongsToMany(\App\Modules\Registrar\Models\Subject::class, 'faculty_subjects')->withTimestamps();
    }

    /** The contract in force today (latest start date that has not ended). */
    public function currentContract(): HasOne
    {
        return $this->hasOne(EmploymentContract::class)->ofMany(
            ['starts_on' => 'max', 'id' => 'max'],
            fn (Builder $q) => $q->where('starts_on', '<=', now()->toDateString())
                ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', now()->toDateString())),
        );
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function leaveCredits(): HasMany
    {
        return $this->hasMany(LeaveCredit::class);
    }

    public function attendanceLogs(): HasMany
    {
        return $this->hasMany(AttendanceLog::class);
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(function () {
            $name = "{$this->last_name}, {$this->first_name}";
            if ($this->middle_name) {
                $name .= ' '.mb_substr($this->middle_name, 0, 1).'.';
            }

            return $this->suffix ? "{$name} {$this->suffix}" : $name;
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('employment_status', EmploymentStatus::active());
    }
}
