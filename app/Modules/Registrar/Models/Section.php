<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UsePolicy(SetupPolicy::class)]
class Section extends Model
{
    use SoftDeletes;

    protected $fillable = ['school_year_id', 'grade_level_id', 'program_id', 'class_schedule', 'name', 'is_block', 'adviser_name', 'capacity'];

    /** @var array<string, mixed> a new section is a block section unless set otherwise (as in the database) */
    protected $attributes = ['is_block' => true, 'class_schedule' => 'regular'];

    protected function casts(): array
    {
        return ['is_block' => 'boolean', 'class_schedule' => ClassSchedule::class];
    }

    /** "Block" (full curriculum load for block-load students) or "Non-block" (subjects for irregular students). */
    public function typeLabel(): string
    {
        return $this->is_block ? 'Block' : 'Non-block';
    }

    /**
     * The class (Regular / Evening) a College curriculum's students take their sections in; null when the
     * curriculum is not a College one (Senior High and Basic Education sections are not split by class).
     */
    public static function classFor(?Curriculum $curriculum): ?ClassSchedule
    {
        if (! $curriculum || $curriculum->department !== Department::College) {
            return null;
        }

        return $curriculum->class_schedule === ClassSchedule::Evening ? ClassSchedule::Evening : ClassSchedule::Regular;
    }

    /** Sections of the curriculum's class (College), or all of them. */
    public function scopeForClassOf(Builder $query, ?Curriculum $curriculum): void
    {
        $query->when(self::classFor($curriculum), fn (Builder $q, ClassSchedule $class) => $q->where('class_schedule', $class));
    }

    /** " · Evening" for an evening section, else "". */
    public function classSuffix(): string
    {
        return $this->class_schedule === ClassSchedule::Evening ? ' · Evening' : '';
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** "Grade 7 - Rizal" */
    protected function label(): Attribute
    {
        return Attribute::get(fn () => "{$this->gradeLevel->name} - {$this->name}");
    }

    public function enrolledCount(?Term $term = null): int
    {
        return $this->enrollments()
            ->where('status', EnrollmentStatus::Enrolled)
            ->when($term, fn ($q) => $q->where('term_id', $term->id))
            ->count();
    }
}
