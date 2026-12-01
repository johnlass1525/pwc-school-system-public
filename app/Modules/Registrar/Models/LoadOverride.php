<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change of a student's maximum units for a term (Override student load). Never edited. */
class LoadOverride extends Model
{
    protected $fillable = ['enrollment_id', 'previous_max', 'new_max', 'approval_no', 'approved_by', 'approved_on', 'changed_by'];

    protected function casts(): array
    {
        return ['previous_max' => 'decimal:1', 'new_max' => 'decimal:1', 'approved_on' => 'date'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
