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
 * A student's entrance data (Registrar > Entrance Data): elementary, secondary and college schools attended, admission
 * date, documents presented (admission requirement names), remarks and Form 17 data (primary and intermediate school
 * and year range, secondary year range). Audited.
 */
class EntranceData extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'student_entrance_data';

    protected $fillable = [
        'student_id', 'elementary_school', 'secondary_school', 'college_school', 'admission_date', 'documents_presented', 'remarks',
        'primary_school', 'primary_from', 'primary_to', 'intermediate_school', 'intermediate_from', 'intermediate_to',
        'secondary_from', 'secondary_to', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'admission_date' => 'date',
            'documents_presented' => 'array',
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
}
