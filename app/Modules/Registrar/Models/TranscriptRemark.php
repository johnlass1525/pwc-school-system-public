<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** Remarks printed on a student's transcript of records (Registrar > TOR Encoding > Multiple Remarks Encoding). Audited. */
class TranscriptRemark extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['student_id', 'remarks', 'updated_by'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
