<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Accounting\Models\Assessment;
use App\Modules\Registrar\Enums\EnrollmentStatus;
use App\Modules\Registrar\Enums\LoadType;
use App\Modules\Registrar\Policies\EnrollmentPolicy;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(EnrollmentPolicy::class)]
class Enrollment extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'student_id', 'term_id', 'grade_level_id', 'program_id', 'curriculum_id', 'section_id', 'load_type', 'max_units', 'status', 'enrolled_at', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'status' => EnrollmentStatus::class,
            'load_type' => LoadType::class,
            'max_units' => 'decimal:1',
            'enrolled_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class)->withTrashed();
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class)->withTrashed();
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class)->withTrashed();
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(EnrollmentSubject::class);
    }

    /** Change of subjects after enrollment (added, dropped, withdrawn, removed, restored). */
    public function subjectChanges(): HasMany
    {
        return $this->hasMany(SubjectChange::class);
    }

    /** Fees charged on this enrollment (Fees & Assessment). */
    public function assessment(): HasOne
    {
        return $this->hasOne(Assessment::class);
    }
}
