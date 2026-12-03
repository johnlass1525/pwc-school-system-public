<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One add / drop / withdraw / removal / restore on Change of subjects. Never edited. */
class SubjectChange extends Model
{
    public const ACTIONS = [
        'add' => 'Added',
        'drop' => 'Dropped',
        'withdraw' => 'Withdrawn',
        'remove' => 'Removed (error in enrollment)',
        'restore' => 'Restored',
        'schedule' => 'Changed schedule',
        'part' => 'Re-assigned units (Lec/Lab)',
    ];

    protected $fillable = ['enrollment_id', 'subject_id', 'action', 'remark', 'section_id', 'reason', 'approved_on', 'changed_by'];

    protected function casts(): array
    {
        return ['approved_on' => 'date'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
