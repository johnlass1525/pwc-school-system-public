<?php

namespace App\Modules\Registrar\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** A room reserved for an activity on a date and time (Enrollment > Rooms Monitoring > Reserve Room). */
class RoomReservation extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    public const RESERVED = 'reserved';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['room_id', 'reserved_on', 'time_from', 'time_to', 'activity', 'requested_by', 'remarks', 'status', 'reserved_by'];

    protected function casts(): array
    {
        return ['reserved_on' => 'date'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function reserver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reserved_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::RESERVED);
    }

    /** "Dec 15, 2026 1:00 PM - 3:00 PM" */
    public function whenText(): string
    {
        return $this->reserved_on?->format('M j, Y').' '.ClassSchedule::formatTime($this->time_from).' - '.ClassSchedule::formatTime($this->time_to);
    }
}
