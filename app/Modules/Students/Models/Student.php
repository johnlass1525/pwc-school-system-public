<?php

namespace App\Modules\Students\Models;

use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\DocumentIssuance;
use App\Modules\Registrar\Models\Enrollment;
use App\Modules\Registrar\Models\EntranceData;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Graduation;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\SubjectCreditation;
use App\Modules\Registrar\Models\Term;
use App\Modules\Registrar\Models\TranscriptRemark;
use App\Modules\Registrar\Models\TransfereeInfo;
use App\Modules\Students\Enums\EntryStatus;
use App\Modules\Students\Enums\Regularity;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Policies\StudentPolicy;
use Database\Factories\Students\StudentFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(StudentPolicy::class)]
class Student extends Authenticatable implements AuditableContract
{
    use Auditable, HasFactory, SoftDeletes;

    protected $hidden = ['portal_password', 'portal_setup_code_hash', 'portal_temporary_password'];

    protected array $auditExclude = ['portal_password', 'portal_setup_code_hash', 'portal_temporary_password'];

    protected $authPasswordName = 'portal_password';

    protected $rememberTokenName = '';

    /** student_no is issued by StudentNumberService, never typed in. */
    protected $fillable = [
        'lrn', 'program_id', 'curriculum_id', 'last_name', 'first_name', 'middle_name', 'suffix', 'birthdate', 'sex', 'nationality',
        'address', 'contact_no', 'email', 'photo_path', 'status',
        // DepEd learner information (SF1, SF10).
        'birthplace', 'mother_tongue', 'ethnic_group', 'religion', 'house_street', 'barangay', 'city', 'province',
        'last_school_deped_id', 'last_school_address', 'last_school_average', 'last_school_completed_on',
        // School record (changed later only via Admission > Change critical info.)
        'entry_status', 'regularity', 'grade_level_id', 'admitted_on', 'entry_term_id',
        'last_school', 'last_school_year', 'public_school', 'previous_course', 'entry_remarks',
    ];

    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
            'sex' => Sex::class,
            'status' => StudentStatus::class,
            'entry_status' => EntryStatus::class,
            'regularity' => Regularity::class,
            'admitted_on' => 'date',
            'public_school' => 'boolean',
            'is_temporary' => 'boolean',
            'last_school_average' => 'decimal:2',
            'portal_password' => 'hashed',
            'portal_requires_setup' => 'boolean',
            'portal_setup_paused' => 'boolean',
            'portal_temporary_password' => 'encrypted',
            'portal_failed_attempts' => 'integer',
            'last_school_completed_on' => 'date',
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

    /** Current year level standing (follows the latest enrollment; corrected via Change critical info.). */
    public function gradeLevel(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class);
    }

    /** The school year and semester the student was first admitted. */
    public function entryTerm(): BelongsTo
    {
        return $this->belongsTo(Term::class, 'entry_term_id');
    }

    public function recordChanges(): HasMany
    {
        return $this->hasMany(StudentRecordChange::class)->latest('id');
    }

    /** Nationality set and not Filipino (fees charged only to foreign students). */
    public function isForeign(): bool
    {
        $nationality = mb_strtolower(trim((string) $this->nationality));

        return $nationality !== '' && ! in_array($nationality, ['filipino', 'filipina', 'philippine', 'philippines'], true);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** Courses / strands the student graduated from (Registrar > Graduates). */
    public function graduations(): HasMany
    {
        return $this->hasMany(Graduation::class);
    }

    /** Schools attended, admission date, documents presented and Form 17 data (Registrar > Entrance Data). */
    public function entranceData(): HasOne
    {
        return $this->hasOne(EntranceData::class);
    }

    /** Transfer details of a transferee (Registrar > Transferee Info Maintenance). */
    public function transfereeInfo(): HasOne
    {
        return $this->hasOne(TransfereeInfo::class);
    }

    /** Curriculum subjects credited from studies elsewhere (Registrar > Subject Units Creditation). */
    public function subjectCreditations(): HasMany
    {
        return $this->hasMany(SubjectCreditation::class);
    }

    /** Remarks printed on the transcript of records (Registrar > TOR Encoding > Multiple Remarks Encoding). */
    public function transcriptRemark(): HasOne
    {
        return $this->hasOne(TranscriptRemark::class);
    }

    /** Documents issued to the student (transcripts, certificates). */
    public function documentIssuances(): HasMany
    {
        return $this->hasMany(DocumentIssuance::class);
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

    public function portalLoginId(): string
    {
        return $this->portal_username_display ?? $this->portal_username ?? $this->student_no;
    }
}
