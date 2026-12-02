<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\ClassSchedule;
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

    protected $fillable = ['program_id', 'major', 'class_schedule', 'code', 'name', 'effective_school_year', 'reference', 'notes', 'is_active'];

    protected $attributes = ['class_schedule' => 'regular'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'class_schedule' => ClassSchedule::class,
        ];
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

    /** "BSIT Curriculum 2021-2022 · Regular (CMO No. 25 s. 2015)" */
    protected function label(): Attribute
    {
        return Attribute::get(function () {
            $label = "{$this->name} · {$this->class_schedule->getLabel()}";

            return $this->reference ? "{$label} ({$this->reference})" : $label;
        });
    }

    /** Course title as printed: "BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY (EVENING PROGRAM)". */
    protected function programTitle(): Attribute
    {
        return Attribute::get(fn () => mb_strtoupper($this->program->name)
            .($this->class_schedule === ClassSchedule::Evening ? ' (EVENING PROGRAM)' : ''));
    }

    /** "2021 - 2022" as written on the prospectus. */
    protected function curriculumYear(): Attribute
    {
        return Attribute::get(fn () => $this->effective_school_year ? str_replace('-', ' - ', $this->effective_school_year) : null);
    }

    /**
     * Default code and name, e.g. "BSIT-2021" / "BSIT Curriculum 2021-2022",
     * "BSIT-EVE-2021" / "BSIT Evening Curriculum 2021-2022" (with major if any).
     */
    public static function suggestCodeAndName(Program $program, ?string $major, ?string $schoolYear, ClassSchedule|string|null $schedule = null): array
    {
        $schedule = $schedule instanceof ClassSchedule ? $schedule : (ClassSchedule::tryFrom((string) $schedule) ?? ClassSchedule::Regular);
        $majorCode = $major ? '-'.strtoupper(collect(preg_split('/\s+/', trim($major)))->map(fn ($w) => mb_substr($w, 0, 1))->implode('')) : '';
        $from = $schoolYear ? explode('-', $schoolYear)[0] : now()->year;
        $evening = $schedule === ClassSchedule::Regular ? '' : $schedule->getLabel().' '; // "Evening", "Private", "Public"

        return [
            'code' => mb_substr(strtoupper($program->code).$majorCode.$schedule->codePart().'-'.$from, 0, 30),
            'name' => trim("{$program->code} ".($major ? "major in {$major} " : '').$evening.'Curriculum '.($schoolYear ?? $from)),
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Newest active curriculum of a program (Regular unless asked): the default for new students. */
    public static function latestFor(Program|int $program, ClassSchedule $schedule = ClassSchedule::Regular): ?self
    {
        $query = fn () => static::query()
            ->where('program_id', $program instanceof Program ? $program->id : $program)
            ->active()
            ->orderByDesc('effective_school_year')
            ->orderByDesc('id');

        return $query()->where('class_schedule', $schedule)->first() ?? $query()->first();
    }

    public function totalUnits(): float
    {
        return (float) $this->subjects()->join('subjects', 'subjects.id', '=', 'curriculum_subjects.subject_id')->sum('subjects.units');
    }
}
