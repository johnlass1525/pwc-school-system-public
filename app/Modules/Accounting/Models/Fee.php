<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\FeeBasis;
use App\Modules\Accounting\Enums\FeeCategory;
use App\Modules\Accounting\Enums\FeeChargeTo;
use App\Modules\Accounting\Policies\FeesPolicy;
use App\Modules\Accounts\Services\SystemParameters;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SchoolYear;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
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
        'term_type', 'charge_to', 'foreign_only', 'yearly', 'charged_once', 'is_optional', 'remarks', 'subject_category',
        'pay_at_cashier',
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
            'pay_at_cashier' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(fn (Fee $fee) => $fee->assertSchoolYearsUnlocked());
        static::deleting(fn (Fee $fee) => $fee->assertSchoolYearsUnlocked());
        static::restoring(fn (Fee $fee) => $fee->assertSchoolYearsUnlocked());
    }

    private function assertSchoolYearsUnlocked(): void
    {
        $parameters = app(SystemParameters::class);
        if ($parameters->feesLocked($this->school_year_id) || $parameters->feesLocked($this->getOriginal('school_year_id'))) {
            throw ValidationException::withMessages(['school_year_id' => 'Fee definitions for this school year are locked in System Administration.']);
        }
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

    /**
     * Hands-on fee: does it apply to this subject? By its one subject, else by subject category
     * (same category ignoring case and extra spaces, as the old system's "Handson sub catg").
     */
    public function coversSubject(?Subject $subject): bool
    {
        if (! $subject) {
            return false;
        }
        if ($this->subject_id) {
            return $this->subject_id === $subject->id;
        }

        return filled($this->subject_category) && self::categoryKey($this->subject_category) === self::categoryKey($subject->category);
    }

    public static function categoryKey(?string $category): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $category)));
    }

    /** "(ITCC 001 - Introduction to Computing)" or "(category: Capstone Project)" for lists. */
    public function handsOnLabel(): ?string
    {
        return match (true) {
            $this->subject !== null => "({$this->subject->code} - {$this->subject->name})",
            filled($this->subject_category) => "({$this->subject_category})",
            default => null,
        };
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
