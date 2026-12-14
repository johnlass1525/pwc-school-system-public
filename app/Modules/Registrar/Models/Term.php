<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UsePolicy(SetupPolicy::class)]
class Term extends Model
{
    protected $fillable = ['school_year_id', 'type', 'starts_on', 'ends_on', 'enrollment_open', 'is_current'];

    protected $with = ['schoolYear'];

    protected function casts(): array
    {
        return [
            'type' => TermType::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'enrollment_open' => 'boolean',
            'is_current' => 'boolean',
        ];
    }

    /** The current semester, set with the current school year on School years. */
    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->first();
    }

    /**
     * The term a school year / semester dropdown starts on: the current semester, or for Pre-Nursery to Grade 10 and
     * Senior High (full-year enrollment) the current school year's Full year.
     */
    public static function defaultFor(?Department $department = null): ?self
    {
        if ($department && ! $department->enrollsPerSemester()) {
            return static::query()->where('type', TermType::FullYear)
                ->whereHas('schoolYear', fn ($q) => $q->where('is_current', true))->first();
        }

        return static::current();
    }

    /**
     * Chronological order of terms (school year start, then full year / 1st / 2nd / summer); ids don't follow it when
     * an old school year is added later (old grades, old balances).
     *
     * @return array{0: string, 1: int}
     */
    public function sortKey(): array
    {
        return [
            $this->schoolYear?->starts_on?->toDateString() ?? (string) $this->schoolYear?->name,
            (int) array_search($this->type, TermType::cases(), true),
        ];
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** "2026-2027 1st Semester" */
    protected function name(): Attribute
    {
        return Attribute::get(fn () => "{$this->schoolYear->name} {$this->type->getLabel()}");
    }
}
