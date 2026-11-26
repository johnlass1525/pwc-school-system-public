<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UsePolicy(SetupPolicy::class)]
class Subject extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'department', 'units', 'is_active'];

    protected function casts(): array
    {
        return [
            'department' => Department::class,
            'units' => 'decimal:1',
            'is_active' => 'boolean',
        ];
    }
}
