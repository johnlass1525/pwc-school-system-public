<?php

namespace App\Modules\Faculty\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class FacultyAttendance extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'faculty_attendance';

    protected $fillable = ['class_schedule_id', 'enrollment_subject_id', 'recorded_by', 'attendance_date', 'status'];

    public const STATUSES = ['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'excused' => 'Excused'];
}
