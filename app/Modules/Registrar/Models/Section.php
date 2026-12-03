<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UsePolicy(SetupPolicy::class)]
class Section extends Model
{
    use SoftDeletes;

    protected $fillable = ['school_year_id', 'grade_level_id', 'program_id', 'name', 'is_block', 'adviser_name', 'capacity'];

    /** @var array<string, mixed> a new section is a block section unless set otherwise (as in the database) */
    protected $attributes = ['is_block' => true];

    protected function casts(): array
    {
        return ['is_block' => 'boolean'];
    }

    /** "Block" (full curriculum load for block-load students) or "Non-block" (subjects for irregular students). */
    public function typeLabel(): string
    {
        return $this->is_block ? 'Block' : 'Non-block';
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
