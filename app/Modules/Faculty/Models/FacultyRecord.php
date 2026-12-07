<?php

namespace App\Modules\Faculty\Models;

use App\Modules\Faculty\Enums\FacultyPage;
use App\Modules\Registrar\Models\ClassSchedule;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class FacultyRecord extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['class_schedule_id', 'enrollment_subject_id', 'student_id', 'created_by', 'kind', 'title', 'recorded_on', 'ends_on', 'details'];

    protected function casts(): array
    {
        return ['kind' => FacultyPage::class, 'recorded_on' => 'date', 'ends_on' => 'date'];
    }

    public function classSchedule(): BelongsTo
    {
        return $this->belongsTo(ClassSchedule::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
