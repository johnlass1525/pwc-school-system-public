<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\RoomType;
use App\Modules\Registrar\Policies\SetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A room in the inventory: location (building, floor, room no.), type, inspection, and capacity.
 * Only rooms "for subject assignment" can be picked on class schedules; "check room conflict"
 * rooms can't hold two classes at the same time.
 */
#[UsePolicy(SetupPolicy::class)]
class Room extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'building', 'floor', 'code', 'name', 'type', 'last_inspected_on', 'remarks',
        'for_subject_assignment', 'check_conflict', 'capacity_regular', 'capacity_irregular', 'capacity', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'type' => RoomType::class,
            'last_inspected_on' => 'date',
            'for_subject_assignment' => 'boolean',
            'check_conflict' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Total capacity defaults to regular + irregular when left empty.
        static::saving(function (Room $room) {
            if (! $room->capacity && ($room->capacity_regular || $room->capacity_irregular)) {
                $room->capacity = (int) $room->capacity_regular + (int) $room->capacity_irregular;
            }
        });
    }

    public function classSchedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(RoomReservation::class);
    }

    /** Rooms that can be picked on class schedules. */
    public function scopeAssignable(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('for_subject_assignment', true);
    }

    /** "BG 101 · Bagobo Building, 1st (Library)" */
    protected function label(): Attribute
    {
        return Attribute::get(function () {
            $where = collect([$this->building, $this->floor])->filter()->implode(', ');

            return $this->code
                .($where ? " · {$where}" : '')
                .($this->name ? " ({$this->name})" : '');
        });
    }
}
