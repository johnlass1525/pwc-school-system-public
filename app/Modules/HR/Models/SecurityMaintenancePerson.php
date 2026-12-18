<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Enums\SecurityMaintenanceType;
use App\Modules\HR\Policies\HrSetupPolicy;
use App\Modules\Students\Enums\Sex;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(HrSetupPolicy::class)]
class SecurityMaintenancePerson extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'security_maintenance_personnel';

    protected $fillable = [
        'personnel_no', 'first_name', 'middle_name', 'last_name', 'suffix', 'sex', 'designation', 'birthdate',
        'date_hired', 'date_separated', 'address', 'contact_no', 'email', 'photo_path',
        'emergency_contact_name', 'emergency_contact_no', 'is_active',
    ];

    protected $hidden = ['archived_profile'];

    protected $auditExclude = ['archived_profile', 'emergency_contact_name', 'emergency_contact_no'];

    protected function casts(): array
    {
        return [
            'designation' => SecurityMaintenanceType::class,
            'sex' => Sex::class,
            'is_active' => 'boolean',
            'birthdate' => 'date',
            'date_hired' => 'date',
            'date_separated' => 'date',
        ];
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => $this->last_name.', '.implode(' ', array_filter([
            $this->first_name,
            $this->middle_name ? mb_substr($this->middle_name, 0, 1).'.' : null,
            $this->suffix,
        ])));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
