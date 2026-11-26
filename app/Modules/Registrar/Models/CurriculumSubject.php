<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UsePolicy(SetupPolicy::class)]
class CurriculumSubject extends Model
{
    protected $fillable = ['grade_level_id', 'program_id', 'term_type', 'subject_id', 'sort_order'];

    protected function casts(): array
    {
        return ['term_type' => TermType::class];
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** Subjects a student in this grade level / program takes in a term of the given type. */
    public function scopeFor(Builder $query, GradeLevel $level, ?Program $program, TermType $termType): Builder
    {
        return $query
            ->where('grade_level_id', $level->id)
            ->where('term_type', $termType)
            ->where(fn (Builder $q) => $program
                ? $q->where('program_id', $program->id)->orWhereNull('program_id')
                : $q->whereNull('program_id'))
            ->orderBy('sort_order');
    }
}
