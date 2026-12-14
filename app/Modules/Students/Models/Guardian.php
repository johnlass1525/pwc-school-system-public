<?php

namespace App\Modules\Students\Models;

use App\Modules\Students\Policies\GuardianPolicy;
use Database\Factories\Students\GuardianFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(GuardianPolicy::class)]
class Guardian extends Authenticatable implements AuditableContract
{
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'last_name', 'first_name', 'middle_name', 'contact_no', 'email', 'address', 'occupation', 'assigned_rfid',
    ];

    protected $hidden = ['portal_password', 'portal_setup_token_hash', 'assigned_rfid'];

    protected array $auditExclude = ['portal_password', 'portal_setup_token_hash', 'assigned_rfid'];

    protected $authPasswordName = 'portal_password';

    protected $rememberTokenName = '';

    protected function casts(): array
    {
        return [
            'portal_password' => 'hashed',
            'portal_enabled' => 'boolean',
            'portal_requires_setup' => 'boolean',
            'portal_failed_attempts' => 'integer',
            'assigned_rfid' => 'encrypted',
        ];
    }

    protected static function newFactory(): GuardianFactory
    {
        return GuardianFactory::new();
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class)
            ->using(GuardianStudent::class)
            ->withPivot(['relationship', 'is_primary'])
            ->withTimestamps();
    }

    public function portalStudents(): BelongsToMany
    {
        return $this->students()->active();
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->middle_name} {$this->last_name}"));
    }
}
