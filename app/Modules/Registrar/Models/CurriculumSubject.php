<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Accounts\Services\SystemParameters;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One subject in a curriculum, at a year level and semester.
 * Rows with a curriculum belong to a Senior High / College curriculum version;
 * rows without one are the grade-level subject list for Nursery to Grade 10.
 */
#[UsePolicy(SetupPolicy::class)]
class CurriculumSubject extends Model
{
    protected $fillable = ['curriculum_id', 'grade_level_id', 'term_type', 'term', 'standing_grade_level_id', 'subject_id', 'sort_order'];

    protected function casts(): array
    {
        return ['term_type' => TermType::class, 'term' => SubjectTerm::class];
    }

    /** Removing a subject from a curriculum also removes it as a prerequisite of the curriculum's other subjects. */
    protected static function booted(): void
    {
        static::saving(fn (CurriculumSubject $row) => $row->assertCurriculaUnlocked());
        static::deleting(function (CurriculumSubject $row): void {
            $row->assertCurriculaUnlocked();
            if ($row->curriculum_id) {
                DB::table('curriculum_subject_prerequisites')
                    ->where('subject_id', $row->subject_id)
                    ->whereIn('curriculum_subject_id', static::query()->where('curriculum_id', $row->curriculum_id)->select('id'))
                    ->delete();
            }
        });
    }

    private function assertCurriculaUnlocked(): void
    {
        $parameters = app(SystemParameters::class);
        if ($parameters->curriculumLocked($this->curriculum_id) || $parameters->curriculumLocked($this->getOriginal('curriculum_id'))) {
            throw ValidationException::withMessages(['subject_id' => 'This curriculum is locked in System Administration.']);
        }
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

    /** Subjects that must be passed before this one can be taken. */
    public function prerequisites(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'curriculum_subject_prerequisites')
            ->withPivot('id') // pivot id = order entered; see prerequisiteCodes()
            ->withTimestamps();
    }

    /** Year level a student must have reached to take the subject ("3rd year standing"), if any. */
    public function standingLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'standing_grade_level_id');
    }

    /** Subjects taken in the same term as this one (or passed before). */
    public function corequisites(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'curriculum_subject_corequisites')
            ->withPivot('id')
            ->withTimestamps();
    }

    /**
     * Pre-requisite column of the prospectus: prerequisites, then "Co-req: ..." and "3rd Year standing" when set.
     */
    public function requirementText(): string
    {
        $coreqs = $this->relationLoaded('corequisites') ? $this->corequisites : $this->corequisites()->get();
        $standing = $this->standing_grade_level_id ? ($this->standingLevel?->name.' standing') : null;

        return collect([
            $this->prerequisiteCodes(),
            $coreqs->isNotEmpty() ? 'Co-req: '.$coreqs->sortBy('pivot.id')->pluck('code')->implode(', ') : null,
            $standing,
        ])->filter()->implode('; ');
    }

    /** Subjects that may be taken in place of this one (options of an elective slot). */
    public function options(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'curriculum_subject_options')
            ->withPivot('id')
            ->withTimestamps();
    }

    /** "GEPE 002, GEPE 001": prerequisite codes in the order they were entered. */
    public function prerequisiteCodes(): string
    {
        return $this->prerequisites->sortBy('pivot.id')->pluck('code')->implode(', ');
    }

    /** Sort key for "earlier term" comparisons: year level, then 1st sem, 2nd sem, summer. */
    public function termRank(): int
    {
        return $this->gradeLevel->sort_order * 10 + match ($this->term_type) {
            TermType::FirstSemester => 1, TermType::SecondSemester => 2, TermType::Summer => 3, default => 0,
        };
    }

    /** Subjects for a year level and term type, from a curriculum version (SHS/College) or the grade level list. */
    public function scopeFor(Builder $query, GradeLevel $level, TermType $termType, ?Curriculum $curriculum = null): Builder
    {
        return $query
            ->where('grade_level_id', $level->id)
            // A full-year load (Pre-Nursery to Grade 10, Senior High) takes every semester's subjects of the year level.
            ->when($termType !== TermType::FullYear, fn (Builder $q) => $q->where('term_type', $termType))
            ->when($curriculum, fn (Builder $q) => $q->where('curriculum_id', $curriculum->id), fn (Builder $q) => $q->whereNull('curriculum_id'))
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
