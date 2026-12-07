<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UsePolicy(SetupPolicy::class)]
class Subject extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code', 'name', 'department', 'units', 'lec_hours', 'lab_hours', 'lec_units', 'lab_units', 'subject_group', 'shs_type', 'is_active',
        'category', 'min_students', 'max_students',
    ];

    protected function casts(): array
    {
        return [
            'department' => Department::class,
            'shs_type' => \App\Modules\Registrar\Enums\ShsSubjectType::class,
            'units' => 'decimal:1',
            'lec_hours' => 'decimal:1',
            'lab_hours' => 'decimal:1',
            'lec_units' => 'decimal:1',
            'lab_units' => 'decimal:1',
            'is_active' => 'boolean',
        ];
    }

    /** Total units = lecture + laboratory units (used for GWA, units earned, transcripts). */
    protected static function booted(): void
    {
        static::saving(function (Subject $subject) {
            $split = (float) $subject->lec_units + (float) $subject->lab_units;

            if ($split > 0 || $subject->isDirty(['lec_units', 'lab_units'])) {
                $subject->units = $split;
            } elseif ((float) $subject->units > 0) {
                // Only a total was given: count it as lecture units.
                $subject->lec_units = $subject->units;
            }
        });
    }

    /** Subjects that count as this one when passed (and the other way round). */
    public function equivalents(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'subject_equivalents', 'subject_id', 'equivalent_subject_id')
            ->withPivot('notes')
            ->withTimestamps();
    }
}
