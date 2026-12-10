<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A message from the registrar shown on the student portal (Registrar > Reports > Message System), to every student or
 * to one department, course / strand or year level, between optional start and end dates.
 */
class RegistrarMessage extends Model
{
    use SoftDeletes;

    protected $fillable = ['title', 'body', 'department', 'program_id', 'grade_level_id', 'starts_on', 'ends_on', 'is_active', 'posted_by'];

    protected function casts(): array
    {
        return [
            'department' => Department::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class)->withTrashed();
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** Active messages shown today to the student (their department, course and year level, or everyone). */
    public function scopeForStudent(Builder $query, Student $student): Builder
    {
        $student->loadMissing(['gradeLevel', 'program']);
        $department = $student->gradeLevel?->department ?? $student->program?->department;
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
            ->where(fn (Builder $q) => $q->whereNull('department')->when($department, fn (Builder $q) => $q->orWhere('department', $department->value)))
            ->where(fn (Builder $q) => $q->whereNull('program_id')->when($student->program_id, fn (Builder $q) => $q->orWhere('program_id', $student->program_id)))
            ->where(fn (Builder $q) => $q->whereNull('grade_level_id')->when($student->grade_level_id, fn (Builder $q) => $q->orWhere('grade_level_id', $student->grade_level_id)))
            ->latest();
    }
}
