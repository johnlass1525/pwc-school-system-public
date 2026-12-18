<?php

namespace App\Modules\HR\Models;

use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class BiometricEnrollment extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['employee_id', 'student_id', 'security_maintenance_id', 'card_hash', 'card_suffix', 'card_number', 'fingerprint', 'fingerprint_bypass', 'revoked_at'];

    protected $hidden = ['card_hash', 'card_number', 'fingerprint'];

    protected array $auditExclude = ['card_hash', 'card_number', 'fingerprint'];

    protected function casts(): array
    {
        return [
            'card_number' => 'encrypted',
            'fingerprint' => 'encrypted',
            'fingerprint_bypass' => 'boolean',
            'revoked_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function securityMaintenance(): BelongsTo
    {
        return $this->belongsTo(SecurityMaintenancePerson::class, 'security_maintenance_id')->withTrashed();
    }

    public function person(): Employee|SecurityMaintenancePerson|Student|null
    {
        return match (true) {
            $this->employee_id !== null => $this->employee,
            $this->security_maintenance_id !== null => $this->securityMaintenance,
            default => $this->student,
        };
    }

    public function punches(): HasMany
    {
        return $this->hasMany(BiometricPunch::class);
    }

    public function isEnrolled(): bool
    {
        return $this->hasCard() && $this->hasFingerprint() && $this->revoked_at === null;
    }

    public function canRecordAttendance(): bool
    {
        return $this->isEnrolled() || ($this->hasCard() && $this->fingerprint_bypass && $this->revoked_at === null);
    }

    public function hasCard(): bool
    {
        return $this->card_hash !== null;
    }

    public function hasFingerprint(): bool
    {
        return ($this->getAttributes()['fingerprint'] ?? null) !== null;
    }
}
