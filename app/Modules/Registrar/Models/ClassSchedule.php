<?php

namespace App\Modules\Registrar\Models;

use App\Modules\HR\Models\Employee;
use App\Modules\Registrar\Enums\ClassComponent;
use App\Modules\Registrar\Enums\OfferingType;
use App\Modules\Registrar\Enums\SubjectTerm;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** One meeting pattern of a section for a subject: days, time, room, instructor. */
#[UsePolicy(SetupPolicy::class)]
class ClassSchedule extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    /** Day codes as used on class programs (M-T-W-TH-F-SAT-S), in week order. */
    public const DAYS = ['M' => 'Mon', 'T' => 'Tue', 'W' => 'Wed', 'TH' => 'Thu', 'F' => 'Fri', 'SAT' => 'Sat', 'S' => 'Sun'];

    protected $fillable = [
        'term_id', 'section_id', 'subject_id', 'curriculum_id', 'component', 'subject_term', 'days',
        'time_from', 'time_to', 'room_id', 'instructor_id', 'offering_type', 'is_requested',
    ];

    protected function casts(): array
    {
        return [
            'days' => 'array',
            'component' => ClassComponent::class,
            'subject_term' => SubjectTerm::class,
            'offering_type' => OfferingType::class,
            'is_requested' => 'boolean',
        ];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class)->withTrashed();
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'instructor_id')->withTrashed();
    }

    /** Days in week order, joined as on class programs: "M-W-F", "T-TH". */
    public static function formatDays(array $days): string
    {
        return collect(array_keys(self::DAYS))->filter(fn ($d) => in_array($d, $days, true))->implode('-');
    }

    public static function formatTime(?string $time): string
    {
        return $time ? Carbon::createFromTimeString($time)->format('g:i A') : '';
    }

    /** "M-W-F 7:30 AM - 8:30 AM" */
    protected function scheduleText(): Attribute
    {
        return Attribute::get(fn () => trim(self::formatDays($this->days ?? []).' '
            .self::formatTime($this->time_from).' - '.self::formatTime($this->time_to)));
    }
}
