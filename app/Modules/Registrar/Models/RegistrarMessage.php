<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A message in the Message System (Registrar > Reports > Message System), like the old system's: for one student or
 * employee (User ID), shown from the effective date to the end date (optional) on the pages it targets. A message with
 * no student or employee is for every student of its department, course / strand and year level (all when empty).
 * Admission documents submitted are posted as a "Submitted: ..." message (source admission_documents).
 */
class RegistrarMessage extends Model
{
    use SoftDeletes;

    /** @var array<string, string> target => label, in the old system's order */
    public const TARGETS = [
        'on_logon' => 'On Logon',
        'advising' => 'Advising',
        'grade_releasing' => 'Grade Releasing',
        'residency_status' => 'Residency Status',
        'grade_encoding_old' => 'Grade Encoding(old)',
        'tor' => 'TOR',
        'course_evaluation' => 'Course Evaluation',
        'payment_screen' => 'Installment and other Payment Screen',
        'student_ledger' => 'Student Ledger',
        'attendance' => 'In Attendance (eSecurity and eDTR)',
    ];

    public const SOURCE_ADMISSION_DOCUMENTS = 'admission_documents';

    /** @var list<string> where a "Submitted: ..." admission documents message is shown */
    public const DOCUMENT_TARGETS = ['advising', 'grade_releasing', 'residency_status', 'on_logon'];

    protected $fillable = ['student_id', 'employee_id', 'title', 'body', 'targets', 'source', 'department', 'program_id', 'grade_level_id',
        'starts_on', 'ends_on', 'is_active', 'posted_by'];

    protected function casts(): array
    {
        return [
            'department' => Department::class,
            'targets' => 'array',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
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

    /** Target labels, in the old system's order. */
    public function targetLabels(): array
    {
        return array_values(array_intersect_key(self::TARGETS, array_flip($this->targets ?? [])));
    }

    /** Past its end date (an "invalid" message in the old system). */
    public function isExpired(): bool
    {
        return $this->ends_on !== null && $this->ends_on->lt(today());
    }

    /** Messages shown today: active, effective and not past the end date. */
    public function scopeValid(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn (Builder $q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }

    /** Messages past their end date. */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->whereNotNull('ends_on')->where('ends_on', '<', now()->toDateString());
    }

    /** Messages for a page (target); messages without targets show everywhere. */
    public function scopeTargeting(Builder $query, ?string $target): Builder
    {
        return $query->when($target, fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('targets')->orWhereJsonContains('targets', $target)));
    }

    /** Valid messages for the student: their own, and those for every student of their department, course and year level. */
    public function scopeForStudent(Builder $query, Student $student, ?string $target = null): Builder
    {
        $student->loadMissing(['gradeLevel', 'program']);
        $department = $student->gradeLevel?->department ?? $student->program?->department;

        return $query->valid()->targeting($target)
            ->where(fn (Builder $q) => $q->where('student_id', $student->id)
                ->orWhere(fn (Builder $q) => $q->whereNull('student_id')->whereNull('employee_id')
                    ->where(fn (Builder $q) => $q->whereNull('department')->when($department, fn (Builder $q) => $q->orWhere('department', $department->value)))
                    ->where(fn (Builder $q) => $q->whereNull('program_id')->when($student->program_id, fn (Builder $q) => $q->orWhere('program_id', $student->program_id)))
                    ->where(fn (Builder $q) => $q->whereNull('grade_level_id')->when($student->grade_level_id, fn (Builder $q) => $q->orWhere('grade_level_id', $student->grade_level_id)))))
            ->latest();
    }

    /** Valid messages for the employee. */
    public function scopeForEmployee(Builder $query, Employee $employee, ?string $target = null): Builder
    {
        return $query->valid()->targeting($target)->where('employee_id', $employee->id)->latest();
    }

    /** The text shown: the message, after the title when there is one. */
    public function text(): string
    {
        return trim(($this->title ? $this->title.': ' : '').$this->body);
    }
}
