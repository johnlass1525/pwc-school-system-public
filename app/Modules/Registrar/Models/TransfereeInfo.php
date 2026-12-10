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
 * A transferee's transfer details (Registrar > Transferee Info Maintenance): previous school address, last year level
 * attended there, reason for transferring, and when the honorable dismissal and the transcript of records / Form 137
 * were received. Audited.
 */
class TransfereeInfo extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['student_id', 'school_address', 'last_year_level', 'transfer_reason', 'honorable_dismissal_on', 'records_received_on', 'remarks', 'updated_by'];

    protected function casts(): array
    {
        return [
            'honorable_dismissal_on' => 'date',
            'records_received_on' => 'date',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** "Complete" when both the honorable dismissal and the records are in, else what is lacking. */
    public function credentialsStatus(): string
    {
        $lacking = array_keys(array_filter([
            'Honorable dismissal' => $this->honorable_dismissal_on === null,
            'TOR / Form 137' => $this->records_received_on === null,
        ]));

        return $lacking === [] ? 'Complete' : 'Lacking: '.implode(', ', $lacking);
    }
}
