<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use App\Modules\Registrar\Enums\DocumentType;
use App\Modules\Registrar\Policies\DocumentIssuancePolicy;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(DocumentIssuancePolicy::class)]
class DocumentIssuance extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['type', 'student_id', 'enrollment_id', 'purpose', 'issued_by', 'issued_at'];

    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'issued_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class)->withTrashed();
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
