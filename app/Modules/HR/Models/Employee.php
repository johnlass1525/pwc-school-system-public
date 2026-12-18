<?php

namespace App\Modules\HR\Models;

use App\Models\User;
use App\Modules\HR\Enums\CivilStatus;
use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Policies\EmployeePolicy;
use App\Modules\Students\Enums\Sex;
use BackedEnum;
use Carbon\CarbonInterface;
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

    protected $fillable = [
        'employee_no', 'biometric_id', 'user_id', 'last_name', 'first_name', 'middle_name', 'suffix', 'birthdate', 'sex',
        'civil_status', 'address', 'contact_no', 'email', 'photo_path', 'department_id', 'position_id', 'supervisor_id', 'edtr_zone_id',
        'employment_status', 'date_hired', 'planned_contract_end', 'date_separated', 'tin', 'sss_no', 'philhealth_no', 'pagibig_no',
        'bank_account_no', 'no_dtr_deductions', 'overtime_pay', 'emergency_contact_name', 'emergency_contact_no', 'max_load_units',
        'salutation', 'security_maintenance_type', 'employment_category', 'employment_type', 'college', 'team', 'place_of_birth',
        'nationality', 'religion', 'peraa_no', 'father_name', 'father_occupation', 'father_is_living',
        'mother_name', 'mother_occupation', 'mother_is_living', 'height_cm', 'weight_lbs', 'blood_type',
        'distinguishing_marks', 'remarks', 'dropdown_labels', 'personnel_details',
    ];

    protected $hidden = ['personnel_details'];

    /** Keep encrypted identifiers and private personal details out of the audit log. */
    protected $auditExclude = [
        'tin', 'sss_no', 'philhealth_no', 'pagibig_no', 'peraa_no', 'bank_account_no',
        'religion', 'father_name', 'father_occupation', 'father_is_living', 'mother_name', 'mother_occupation',
        'mother_is_living', 'height_cm', 'weight_lbs', 'blood_type', 'distinguishing_marks', 'remarks', 'dropdown_labels', 'personnel_details',
    ];

    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
            'supervisor_id' => 'integer',
            'max_load_units' => 'decimal:1',
            'date_hired' => 'date',
            'planned_contract_end' => 'date',
            'date_separated' => 'date',
            'sex' => Sex::class,
            'civil_status' => CivilStatus::class,
            'employment_status' => EmploymentStatus::class,
            'security_maintenance_type' => SecurityMaintenanceType::class,
            'tin' => 'encrypted',
            'sss_no' => 'encrypted',
            'philhealth_no' => 'encrypted',
            'pagibig_no' => 'encrypted',
            'peraa_no' => 'encrypted',
            'bank_account_no' => 'encrypted',
            'no_dtr_deductions' => 'boolean',
            'overtime_pay' => 'boolean',
            'father_is_living' => 'boolean',
            'mother_is_living' => 'boolean',
            'height_cm' => 'decimal:2',
            'weight_lbs' => 'decimal:2',
            'dropdown_labels' => 'array',
            'personnel_details' => 'encrypted:array',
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

    public function edtrZone(): BelongsTo
    {
        return $this->belongsTo(EdtrZone::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supervisor_id')->withTrashed();
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(EmploymentContract::class);
    }

    public function previousEmployments(): HasMany
    {
        return $this->hasMany(EmployeePreviousEmployment::class);
    }

    public function serviceRecords(): HasMany
    {
        return $this->hasMany(EmployeeServiceRecord::class);
    }

    public function educationRecords(): HasMany
    {
        return $this->hasMany(EmployeeEducationRecord::class);
    }

    public function personnelRecords(): HasMany
    {
        return $this->hasMany(EmployeePersonnelRecord::class);
    }

    public function rehires(): HasMany
    {
        return $this->hasMany(EmployeeRehire::class);
    }

    /** @return array{skills: string, languages: string} */
    public function competencyRevisions(): array
    {
        $details = $this->personnel_details;

        return [
            'skills' => hash('sha256', serialize($details['skills'] ?? [])),
            'languages' => hash('sha256', serialize($details['languages'] ?? [])),
        ];
    }

    public function employedOn(CarbonInterface $date): bool
    {
        $date = $date->copy()->startOfDay();

        return (bool) $this->date_hired?->lte($date)
            && ($this->date_separated === null || $this->date_separated->gte($date))
            && ! $this->rehires->contains(fn (EmployeeRehire $rehire): bool => $date->gt($rehire->separated_on) && $date->lt($rehire->rehired_on));
    }

    public function officialBusinessEntries(): HasMany
    {
        return $this->hasMany(EmployeeOfficialBusiness::class);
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

    protected function age(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->birthdate?->age);
    }

    protected function lengthOfService(): Attribute
    {
        return Attribute::get(function (): ?string {
            $lastDay = $this->date_separated ?? today();

            if ($this->date_hired === null || $this->date_hired->gt($lastDay)) {
                return null;
            }

            return $this->date_hired->diffAsCarbonInterval($lastDay, skip: ['week'])
                ->forHumans(['join' => true]);
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('employment_status', EmploymentStatus::active());
    }

    public function isEligibleForLeave(): bool
    {
        return ! $this->trashed() && in_array($this->employment_status, EmploymentStatus::eligibleForLeave(), true);
    }

    /** @return array{id: int, name: string, value: string}|null */
    public function dropdownSelection(string $field): ?array
    {
        $selection = $this->dropdown_labels[$field] ?? null;
        $value = match (true) {
            ($attribute = $this->getAttribute($field)) instanceof BackedEnum => $attribute->value,
            is_bool($attribute) => (int) $attribute,
            default => $attribute,
        };

        return $selection !== null && (string) $value === $selection['value'] ? $selection : null;
    }
}
