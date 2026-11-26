<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UsePolicy(SetupPolicy::class)]
class Term extends Model
{
    protected $fillable = ['school_year_id', 'type', 'starts_on', 'ends_on', 'enrollment_open'];

    protected $with = ['schoolYear'];

    protected function casts(): array
    {
        return [
            'type' => TermType::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'enrollment_open' => 'boolean',
        ];
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** "2026-2027 1st Semester" */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => "{$this->schoolYear->name} {$this->type->getLabel()}");
    }
}
