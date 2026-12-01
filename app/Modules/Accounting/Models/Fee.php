<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\FeeChargeTo;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Accounting\Policies\FeesPolicy;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * One line of the fee table of a school year. Blank department / program / grade level / semester = all.
 * A course with fees of its own in a category uses only those (its own list) for that category.
 */
#[UsePolicy(FeesPolicy::class)]
class Fee extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'school_year_id', 'category', 'name', 'basis', 'amount', 'department', 'program_id', 'grade_level_id',
        'subject_id', 'counts_as_tuition', 'is_active',
        'term_type', 'charge_to', 'foreign_only', 'yearly', 'charged_once', 'is_optional', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'category' => FeeCategory::class,
            'basis' => FeeBasis::class,
            'department' => Department::class,
            'amount' => 'decimal:2',
            'counts_as_tuition' => 'boolean',
            'is_active' => 'boolean',
            'term_type' => TermType::class,
            'charge_to' => FeeChargeTo::class,
            'foreign_only' => 'boolean',
            'yearly' => 'boolean',
            'charged_once' => 'boolean',
            'is_optional' => 'boolean',
        ];
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class)->withTrashed();
    }

    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    /** Tuition fees, and other fees set as tuition. */
    public function isTuition(): bool
    {
        return $this->category === FeeCategory::Tuition || $this->counts_as_tuition;
    }

    /** "College · BSIT · 1st Year" or "All students". */
    public function appliesToLabel(): string
    {
        $parts = array_filter([
            $this->department?->getLabel(),
            $this->program?->code,
            $this->gradeLevel?->name,
        ]);

        return $parts ? implode(' · ', $parts) : 'All students';
    }
}
