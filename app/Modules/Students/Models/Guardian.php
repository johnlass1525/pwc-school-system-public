<?php

namespace App\Modules\Students\Models;

use App\Modules\Students\Policies\GuardianPolicy;
use Database\Factories\Students\GuardianFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(GuardianPolicy::class)]
class Guardian extends Model implements AuditableContract
{
    use Auditable, HasFactory, SoftDeletes;

    protected $fillable = [
        'last_name', 'first_name', 'middle_name', 'contact_no', 'email', 'address', 'occupation',
    ];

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

    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->middle_name} {$this->last_name}"));
    }
}
