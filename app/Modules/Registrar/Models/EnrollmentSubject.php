<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\SubjectRemark;
use App\Modules\Registrar\Enums\SubjectTerm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class EnrollmentSubject extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['enrollment_id', 'subject_id', 'term', 'final_grade', 'remark', 'prerequisite_override'];

    protected function casts(): array
    {
        return [
            'final_grade' => 'decimal:2',
            'remark' => SubjectRemark::class,
            'term' => SubjectTerm::class,
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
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
