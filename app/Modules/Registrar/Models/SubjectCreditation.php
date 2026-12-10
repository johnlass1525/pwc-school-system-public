<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A curriculum subject credited to a student from studies elsewhere (Registrar > Subject Units Creditation): the school
 * and the subject taken there, its grade and the units credited. Counted as passed on the checklist. Audited.
 */
class SubjectCreditation extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['student_id', 'subject_id', 'taken_at', 'taken_code', 'taken_title', 'grade', 'units_credited', 'credited_on', 'remarks', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'grade' => 'decimal:2',
            'units_credited' => 'decimal:1',
            'credited_on' => 'date',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** "Credited from Rizal College (CS101 Programming 1)". */
    public function description(): string
    {
        $taken = trim(collect([$this->taken_code, $this->taken_title])->filter()->implode(' '));

        return 'Credited'.($this->taken_at ? " from {$this->taken_at}" : '').($taken !== '' ? " ({$taken})" : '');
    }
}
