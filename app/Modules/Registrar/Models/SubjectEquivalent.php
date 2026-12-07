<?php

namespace App\Modules\Registrar\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * Passing the subject counts as passing its equivalent (stored in both directions). Used for shiftees and
 * students moved to a newer curriculum. Audited.
 */
class SubjectEquivalent extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['subject_id', 'equivalent_subject_id', 'notes'];

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function equivalent(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'equivalent_subject_id')->withTrashed();
    }
}
