<?php

namespace App\Modules\Students\Models;

use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\Program;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Policies\StudentPolicy;
use Database\Factories\Students\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(StudentPolicy::class)]
class Student extends Model implements AuditableContract
{
    use Auditable, HasFactory, SoftDeletes;

    /** student_no is issued by StudentNumberService, never typed in. */
    protected $fillable = [
        'lrn', 'program_id', 'curriculum_id', 'last_name', 'first_name', 'middle_name', 'suffix', 'birthdate', 'sex',
        'address', 'contact_no', 'email', 'photo_path', 'status',
    ];

    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
            'sex' => Sex::class,
            'status' => StudentStatus::class,
        ];
    }

    /** Keep course and curriculum consistent: the curriculum decides the course. */
    protected static function booted(): void
    {
        static::saving(function (Student $student) {
            if ($student->curriculum_id) {
                $student->program_id = Curriculum::query()->withTrashed()->whereKey($student->curriculum_id)->value('program_id');
            } elseif (! $student->program_id) {
                $student->curriculum_id = null;
            }
        });
    }

    protected static function newFactory(): StudentFactory
    {
        return StudentFactory::new();
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class)
            ->using(GuardianStudent::class)
            ->withPivot(['relationship', 'is_primary'])
            ->withTimestamps();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** Senior High strand or College program (Registrar). */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class)->withTrashed();
    }

    /** The curriculum version the student follows (Registrar). */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class)->withTrashed();
    }

    /** "Dela Cruz, Juan P. Jr." */
    protected function fullName(): Attribute
    {
        return Attribute::get(function () {
            $name = "{$this->last_name}, {$this->first_name}";
            if ($this->middle_name) {
                $name .= ' '.mb_substr($this->middle_name, 0, 1).'.';
            }

            return $this->suffix ? "{$name} {$this->suffix}" : $name;
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', StudentStatus::Active);
    }
}
