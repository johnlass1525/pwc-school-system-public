<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\SubjectTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class EnrollmentSubject extends Model implements AuditableContract
{
    use Auditable;

    public const CLASS_SECTION = 'coalesce(enrollment_subjects.section_id, enrollments.section_id)';

    protected $fillable = [
        'enrollment_id', 'subject_id', 'section_id', 'term', 'part', 'final_grade', 'final_percentage', 'remark', 'prerequisite_override',
        'dropped_on', 'drop_reason', 'hide_on_records', 'taken_at', 'taken_code', 'taken_title', 'credit_earned', 'is_internship',
    ];

    protected function casts(): array
    {
        return [
            'final_grade' => 'decimal:2',
            'final_percentage' => 'decimal:2',
            'remark' => SubjectRemark::class,
            'term' => SubjectTerm::class,
            'dropped_on' => 'date',
            'hide_on_records' => 'boolean',
            'credit_earned' => 'decimal:1',
            'is_internship' => 'boolean',
            'repeat_marked_at' => 'datetime',
        ];
    }

    /** @var array<string, string> part enrolled (Re-assign units): null = lecture and laboratory */
    public const PARTS = ['lec' => 'Lecture only', 'lab' => 'Lab only'];

    /** "Lecture + Lab", "Lecture only" or "Lab only". */
    public function partLabel(): string
    {
        return self::PARTS[$this->part] ?? 'Lecture + Lab';
    }

    /** Units counted for the load and tuition: the subject's units, or only its lecture or laboratory units. */
    public function unitsEnrolled(): float
    {
        return match ($this->part) {
            'lec' => (float) $this->subject->lec_units,
            'lab' => (float) $this->subject->lab_units,
            default => (float) $this->subject->units,
        };
    }

    /** Units credited when passed: the credit earned set for a cross-enrolled subject, else the units enrolled. */
    public function unitsCredited(): float
    {
        return $this->credit_earned !== null ? (float) $this->credit_earned : $this->unitsEnrolled();
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    /** Section the subject is taken in when it isn't the enrollment's own section. */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function repeatMarker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'repeat_marked_by');
    }

    /** Current roster used for seat limits and minimum-size monitoring. */
    public function scopeClassRoster(Builder $query): Builder
    {
        return $query->join('enrollments', 'enrollments.id', '=', 'enrollment_subjects.enrollment_id')
            ->whereNull('enrollments.deleted_at')->where('enrollments.status', EnrollmentStatus::Enrolled)
            ->where(fn (Builder $rows): Builder => $rows->whereNull('enrollment_subjects.remark')
                ->orWhereNotIn('enrollment_subjects.remark', SubjectRemark::dropped()));
    }

    /** The section whose class schedule applies: this subject's own, else the enrollment's. */
    public function effectiveSectionId(): ?int
    {
        return $this->section_id ?? $this->enrollment?->section_id;
    }

    public function isDropped(): bool
    {
        return (bool) $this->remark?->isDropped();
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }

    public function gradeFor(string $period): ?Grade
    {
        return $this->grades->firstWhere('period', $period);
    }
}
