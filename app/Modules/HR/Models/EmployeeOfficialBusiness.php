<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Policies\HrSetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(HrSetupPolicy::class)]
class EmployeeOfficialBusiness extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $table = 'employee_official_business_entries';

    protected $fillable = [
        'purpose', 'destination', 'starts_on', 'ends_on', 'is_partial_day',
        'departure_time', 'arrival_time', 'comments', 'logout_verified',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'is_partial_day' => 'boolean',
            'logout_verified' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (EmployeeOfficialBusiness $entry): void {
            if ($entry->is_partial_day) {
                $entry->ends_on = $entry->starts_on;

                return;
            }

            $entry->ends_on ??= $entry->starts_on;
            $entry->departure_time = null;
            $entry->arrival_time = null;
        });
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function dateLabel(): string
    {
        $start = $this->starts_on->format('M j, Y');

        return $this->starts_on->isSameDay($this->ends_on) ? $start : $start.' – '.$this->ends_on->format('M j, Y');
    }

    public function timeLabel(): ?string
    {
        if (! $this->is_partial_day) {
            return null;
        }

        return $this->timeOnEntryDate($this->departure_time)->format('g:i A')
            .' – '.$this->timeOnEntryDate($this->arrival_time)->format('g:i A');
    }

    public function durationLabel(): string
    {
        if ($this->is_partial_day) {
            $minutes = (int) $this->timeOnEntryDate($this->departure_time)->diffInMinutes($this->timeOnEntryDate($this->arrival_time));

            return $minutes.' '.($minutes === 1 ? 'min' : 'mins');
        }

        $days = (int) $this->starts_on->diffInDays($this->ends_on) + 1;

        return $days.' '.($days === 1 ? 'day' : 'days');
    }

    private function timeOnEntryDate(string $time): Carbon
    {
        return Carbon::parse($this->starts_on->toDateString().' '.$time);
    }
}
