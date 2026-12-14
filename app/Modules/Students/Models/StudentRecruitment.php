<?php

namespace App\Modules\Students\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** How a student came to the school (Admission > Recruitment Info): source, recruiter and date. One per student. */
class StudentRecruitment extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    /** @var array<string, string> how the student learned of the school */
    public const SOURCES = [
        'referral' => 'Referral',
        'career_orientation' => 'Career orientation / school visit',
        'social_media' => 'Social media',
        'website' => 'Website',
        'flyers' => 'Flyers / posters / tarpaulin',
        'radio_tv' => 'Radio / TV',
        'walk_in' => 'Walk-in',
        'alumni' => 'Alumni / relative studied here',
        'other' => 'Other',
    ];

    /** @var array<string, string> who recruited the student */
    public const RECRUITER_TYPES = [
        'faculty' => 'Faculty',
        'staff' => 'Staff',
        'student' => 'Student',
        'alumni' => 'Alumni',
        'agent' => 'Agent / partner',
        'other' => 'Other',
    ];

    protected $fillable = ['student_id', 'source', 'recruited_by', 'recruiter_type', 'recruited_on', 'remarks', 'encoded_by'];

    protected function casts(): array
    {
        return ['recruited_on' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function encoder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encoded_by');
    }
}
