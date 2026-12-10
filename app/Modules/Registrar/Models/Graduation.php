<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\GraduationHonor;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** A student's graduation from a course / strand (curriculum): date, honors and CHED Special Order number. Audited. */
class Graduation extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['student_id', 'program_id', 'curriculum_id', 'term_id', 'department', 'graduated_on', 'honor', 'special_order_no', 'remarks', 'recorded_by'];

    protected function casts(): array
    {
        return [
            'graduated_on' => 'date',
            'honor' => GraduationHonor::class,
            'department' => Department::class,
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class)->withTrashed();
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class)->withTrashed();
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
