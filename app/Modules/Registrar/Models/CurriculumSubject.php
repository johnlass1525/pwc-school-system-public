<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One subject in a curriculum, at a year level and semester.
 * Rows with a curriculum belong to a Senior High / College curriculum version;
 * rows without one are the grade-level subject list for Nursery to Grade 10.
 */
#[UsePolicy(SetupPolicy::class)]
class CurriculumSubject extends Model
{
    protected $fillable = ['curriculum_id', 'grade_level_id', 'term_type', 'subject_id', 'sort_order'];

    protected function casts(): array
    {
        return ['term_type' => TermType::class];
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    /** Subjects for a year level and term type, from a curriculum version (SHS/College) or the grade level list. */
    public function scopeFor(Builder $query, GradeLevel $level, TermType $termType, ?Curriculum $curriculum = null): Builder
    {
        return $query
            ->where('grade_level_id', $level->id)
            ->where('term_type', $termType)
            ->when($curriculum, fn (Builder $q) => $q->where('curriculum_id', $curriculum->id), fn (Builder $q) => $q->whereNull('curriculum_id'))
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
