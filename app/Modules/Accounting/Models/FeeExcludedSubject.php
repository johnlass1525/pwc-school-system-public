<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Policies\FeesPolicy;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A subject whose units are not charged tuition in a school year. */
#[UsePolicy(FeesPolicy::class)]
class FeeExcludedSubject extends Model
{
    protected $fillable = ['school_year_id', 'subject_id', 'reason'];

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }
}
