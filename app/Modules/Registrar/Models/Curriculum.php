<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Policies\SetupPolicy;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A version of a program's prospectus (e.g. BSEd 2018 under CMO No. 75 s. 2017):
 * the subjects per year level and semester. Students keep the curriculum they were admitted under.
 */
#[UsePolicy(SetupPolicy::class)]
class Curriculum extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'curricula';

    protected $fillable = ['program_id', 'major', 'code', 'name', 'effective_school_year', 'reference', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class)->withTrashed();
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(CurriculumSubject::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    /** "BSEd Curriculum 2018 (CMO No. 75 s. 2017)" */
    protected function label(): Attribute
    {
        return Attribute::get(fn () => $this->reference ? "{$this->name} ({$this->reference})" : $this->name);
    }

    /** "2021 - 2022" as written on the prospectus. */
    protected function curriculumYear(): Attribute
    {
        return Attribute::get(fn () => $this->effective_school_year ? str_replace('-', ' - ', $this->effective_school_year) : null);
    }

    /** Default code and name, e.g. "BSIT-2021" / "BSIT Curriculum 2021-2022" (with major if any). */
    public static function suggestCodeAndName(Program $program, ?string $major, ?string $schoolYear): array
    {
        $majorCode = $major ? '-'.strtoupper(collect(preg_split('/\s+/', trim($major)))->map(fn ($w) => mb_substr($w, 0, 1))->implode('')) : '';
        $from = $schoolYear ? explode('-', $schoolYear)[0] : now()->year;

        return [
            'code' => mb_substr(strtoupper($program->code).$majorCode.'-'.$from, 0, 30),
            'name' => trim("{$program->code} ".($major ? "major in {$major} " : '').'Curriculum '.($schoolYear ?? $from)),
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Newest active curriculum of a program: the default for new students. */
    public static function latestFor(Program|int $program): ?self
    {
        return static::query()
            ->where('program_id', $program instanceof Program ? $program->id : $program)
            ->active()
            ->orderByDesc('effective_school_year')
            ->orderByDesc('id')
            ->first();
    }

    public function totalUnits(): float
    {
        return (float) $this->subjects()->join('subjects', 'subjects.id', '=', 'curriculum_subjects.subject_id')->sum('subjects.units');
    }
}
