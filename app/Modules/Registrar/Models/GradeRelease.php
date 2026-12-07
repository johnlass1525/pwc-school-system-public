<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use App\Modules\Registrar\Enums\Department;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** Grades > Grade Releasing: a grading period of a term released to the students of a department. Audited. */
class GradeRelease extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['term_id', 'department', 'period', 'released_by', 'released_at'];

    protected function casts(): array
    {
        return ['department' => Department::class, 'released_at' => 'datetime'];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }
}
