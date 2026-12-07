<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use App\Modules\Registrar\Enums\GradeSheetStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * One grading period of one subject of one section in a term: the teacher's grades for the class, which the
 * registrar verifies before students see them. Changed only through GradeSheetService; audited.
 */
class GradeSheet extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['term_id', 'section_id', 'subject_id', 'period', 'status', 'submitted_by', 'submitted_at', 'verified_by', 'verified_at', 'return_reason'];

    protected $attributes = ['status' => 'encoded'];

    protected function casts(): array
    {
        return ['status' => GradeSheetStatus::class, 'submitted_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
