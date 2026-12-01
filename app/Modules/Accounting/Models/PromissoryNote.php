<?php

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Accounting\Enums\PromissoryStatus;
use App\Modules\Accounting\Policies\PromissoryNotePolicy;
use App\Modules\Registrar\Models\Term;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** Promissory note (PN): lets a student enroll for a term without the downpayment, promising to pay by a date. */
#[UsePolicy(PromissoryNotePolicy::class)]
class PromissoryNote extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['pn_no', 'student_id', 'term_id', 'amount', 'promised_on', 'reason', 'approved_by', 'status', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'promised_on' => 'date', 'status' => PromissoryStatus::class];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
