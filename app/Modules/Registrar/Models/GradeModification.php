<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Grades > Grade Modification: a grade changed after its sheet was submitted or verified, with the reason and who
 * approved it; period "final" is an INC converted to a failing grade. The grade itself is audited as well.
 */
class GradeModification extends Model
{
    public const FINAL = 'final';

    protected $fillable = ['enrollment_subject_id', 'period', 'old_grade', 'new_grade', 'reason', 'approved_by', 'modified_by'];

    protected function casts(): array
    {
        return ['old_grade' => 'decimal:2', 'new_grade' => 'decimal:2'];
    }

    public function enrollmentSubject(): BelongsTo
    {
        return $this->belongsTo(EnrollmentSubject::class);
    }

    public function modifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modified_by');
    }
}
