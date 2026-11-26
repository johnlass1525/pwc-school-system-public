<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\ClassComponent;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UsePolicy(SetupPolicy::class)]
class Room extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'building', 'capacity', 'type', 'is_active'];

    protected function casts(): array
    {
        return ['type' => ClassComponent::class, 'is_active' => 'boolean'];
    }

    /** "CL-1 (Computer Laboratory 1)" */
    protected function label(): Attribute
    {
        return Attribute::get(fn () => $this->name ? "{$this->code} ({$this->name})" : $this->code);
    }
}
