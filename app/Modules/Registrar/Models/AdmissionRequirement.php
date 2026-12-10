<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\Department;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A document a new student presents on admission (Form 138, PSA birth certificate, ...). A blank department, course or
 * school year means it applies to all of them.
 */
class AdmissionRequirement extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'department', 'program_id', 'school_year_id', 'sort', 'is_active'];

    protected function casts(): array
    {
        return [
            'department' => Department::class,
            'is_active' => 'boolean',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class)->withTrashed();
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    /** Active requirements for this department, course and school year of entry, in order. */
    public function scopeFor(Builder $query, ?Department $department, ?int $programId, ?int $schoolYearId): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('department')->when($department, fn (Builder $q) => $q->orWhere('department', $department->value)))
            ->where(fn (Builder $q) => $q->whereNull('program_id')->when($programId, fn (Builder $q) => $q->orWhere('program_id', $programId)))
            ->where(fn (Builder $q) => $q->whereNull('school_year_id')->when($schoolYearId, fn (Builder $q) => $q->orWhere('school_year_id', $schoolYearId)))
            ->orderBy('sort')->orderBy('name');
    }
}
