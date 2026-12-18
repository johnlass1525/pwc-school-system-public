<?php

namespace App\Models;

use App\Modules\Accounts\Policies\UserPolicy;
use App\Modules\HR\Models\Employee;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['username', 'name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
#[UsePolicy(UserPolicy::class)]
class User extends Authenticatable implements AuditableContract, FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, HasRoles, Notifiable;

    /** Never write password hashes or session tokens to the audit log. */
    protected array $auditExclude = ['password', 'remember_token', 'last_login_at'];

    protected string $guard_name = 'web';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'excluded_pages' => 'array',
        ];
    }

    /** The HR record of this staff member, if linked. */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * Only active staff with a role or at least one page given directly may sign in to the admin panel.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'faculty') {
            return $this->canAccessFacultyPortal();
        }

        return $this->is_active !== false && $this->isWithinValidityPeriod()
            && ($this->roles()->exists() || $this->permissions()->exists());
    }

    public function canAccessFacultyPortal(): bool
    {
        return $this->is_active !== false && $this->isWithinValidityPeriod() && $this->hasRole('teacher');
    }

    private function isWithinValidityPeriod(): bool
    {
        $today = today();
        $tooEarly = $this->valid_from?->gt($today);
        $expired = $this->valid_until?->lt($today);

        return (! $tooEarly && ! $expired) || $this->hasRole('super_admin');
    }
}
