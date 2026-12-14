<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Accounts\Services\SystemParameters;
use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Policies\SetupPolicy;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A version of a program's prospectus (e.g. BSEd 2018 under CMO No. 75 s. 2017), or of a Preschool, Elementary or
 * Junior High curriculum (no program, e.g. "JHS Curriculum 2026-2027"): the subjects per year level and semester.
 * Students keep the curriculum they were admitted under.
 */
#[UsePolicy(SetupPolicy::class)]
class Curriculum extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'curricula';

    protected $fillable = ['department', 'program_id', 'major', 'class_schedule', 'code', 'name', 'effective_school_year', 'reference', 'notes', 'is_active'];

    protected $attributes = ['class_schedule' => 'regular'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'class_schedule' => ClassSchedule::class,
            'department' => Department::class,
        ];
    }

    /** A strand or course curriculum takes its course's department. */
    protected static function booted(): void
    {
        static::saving(function (Curriculum $curriculum): void {
            $curriculum->assertUnlocked();
            if ($curriculum->program_id && ($curriculum->isDirty('program_id') || ! $curriculum->department)) {
                $curriculum->department = Program::query()->withTrashed()->whereKey($curriculum->program_id)->value('department');
            }
        });
        static::deleting(fn (Curriculum $curriculum) => $curriculum->assertUnlocked());
        static::restoring(fn (Curriculum $curriculum) => $curriculum->assertUnlocked());
    }

    public function assertUnlocked(): void
    {
        if ($this->exists && app(SystemParameters::class)->curriculumLocked($this->getKey())) {
            throw ValidationException::withMessages(['curriculum' => 'This curriculum is locked in System Administration.']);
        }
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

    /** Preschool, Elementary or Junior High curriculum: it has no course (strand or degree program). */
    public function isForGradeSchool(): bool
    {
        return $this->program_id === null;
    }

    /** Course title as printed: "BACHELOR OF SCIENCE IN INFORMATION TECHNOLOGY (EVENING PROGRAM)", or "JUNIOR HIGH SCHOOL". */
    protected function programTitle(): Attribute
    {
        return Attribute::get(fn () => $this->program
            ? mb_strtoupper($this->program->name).($this->class_schedule === ClassSchedule::Evening && ! str_contains(mb_strtoupper($this->program->name), 'EVENING') ? ' (EVENING PROGRAM)' : '')
            : mb_strtoupper($this->department?->getLabel() ?? ''));
    }

    /** Code prefix of a department curriculum: "PRESCHOOL-2026", "ELEM-2026", "JHS-2026". */
    public static function departmentCode(Department $department): string
    {
        return match ($department) {
            Department::Preschool => 'PRESCHOOL',
            Department::Elementary => 'ELEM',
            Department::JuniorHigh => 'JHS',
            Department::SeniorHigh => 'SHS',
            Department::College => 'COLLEGE',
        };
    }

    /** "2021 - 2022" as written on the prospectus. */
    protected function curriculumYear(): Attribute
    {
        return Attribute::get(fn () => $this->effective_school_year ? str_replace('-', ' - ', $this->effective_school_year) : null);
    }

    /**
     * Default code and name, e.g. "BSIT-2021" / "BSIT Curriculum 2021-2022",
     * "BSIT-EVE-2021" / "BSIT Evening Curriculum 2021-2022" (with major if any), "JHS-2026" / "JHS Curriculum 2026-2027".
     */
    public static function suggestCodeAndName(Program|Department $program, ?string $major, ?string $schoolYear, ClassSchedule|string|null $schedule = null): array
    {
        $schedule = $schedule instanceof ClassSchedule ? $schedule : (ClassSchedule::tryFrom((string) $schedule) ?? ClassSchedule::Regular);
        $majorCode = $major ? '-'.strtoupper(collect(preg_split('/\s+/', trim($major)))->map(fn ($w) => mb_substr($w, 0, 1))->implode('')) : '';
        $from = $schoolYear ? explode('-', $schoolYear)[0] : now()->year;
        $evening = $schedule === ClassSchedule::Regular ? '' : $schedule->getLabel().' '; // "Evening", "Private", "Public"

        $prefix = $program instanceof Program ? $program->code : self::departmentCode($program);

        return [
            'code' => mb_substr(strtoupper($prefix).$majorCode.$schedule->codePart().'-'.$from, 0, 30),
            'name' => trim("{$prefix} ".($major ? "major in {$major} " : '').$evening.'Curriculum '.($schoolYear ?? $from)),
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

    /** Newest active Preschool, Elementary or Junior High curriculum: the default for students new to that department. */
    public static function latestForDepartment(Department $department): ?self
    {
        return static::query()
            ->where('department', $department)
            ->whereNull('program_id')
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
