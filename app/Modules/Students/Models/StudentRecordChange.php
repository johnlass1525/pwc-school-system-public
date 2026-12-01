<?php

namespace App\Modules\Students\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change made on Admission > Change critical info., with the reason. Never edited or deleted. */
class StudentRecordChange extends Model
{
    public const OPERATIONS = [
        'student_no' => 'Change student ID',
        'entry_status' => 'Change entry status',
        'entry_info' => 'Change entry information (other)',
        'year_level' => 'Change year level',
        'course' => 'Change course / curriculum',
        'regularity' => 'Change regularity status',
    ];

    protected $fillable = ['student_id', 'operation', 'old_values', 'new_values', 'reason', 'changed_by'];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }

    public function getOperationLabelAttribute(): string
    {
        return self::OPERATIONS[$this->operation] ?? $this->operation;
    }
}
