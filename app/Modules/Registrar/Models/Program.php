<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UsePolicy(SetupPolicy::class)]
class Program extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'major', 'classification', 'offering', 'class_schedule', 'department', 'is_active'];

    protected function casts(): array
    {
        return [
            'department' => Department::class,
            'class_schedule' => \App\Modules\Registrar\Enums\ClassSchedule::class,
            'is_active' => 'boolean',
        ];
    }

    public function curricula(): HasMany
    {
        return $this->hasMany(Curriculum::class);
    }
}
