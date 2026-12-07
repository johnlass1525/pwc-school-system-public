<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Enums\EdtrScheduleType;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class EdtrWorkSchedule extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = [
        'employee_id', 'starts_on', 'ends_on', 'time_in', 'time_out', 'weekday',
        'schedule_type', 'break_starts_at', 'break_ends_at', 'required_minutes',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'weekday' => 'integer',
            'schedule_type' => EdtrScheduleType::class,
            'required_minutes' => 'integer',
        ];
    }

    public function isSpecificDate(): bool
    {
        return $this->weekday === null && ($this->ends_on?->eq($this->starts_on) ?? false);
    }

    protected function startsOn(): Attribute
    {
        return Attribute::set(fn (mixed $date): string => $this->asDateTime($date)->toDateString());
    }

    protected function endsOn(): Attribute
    {
        return Attribute::set(fn (mixed $date): ?string => blank($date) ? null : $this->asDateTime($date)->toDateString());
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}
