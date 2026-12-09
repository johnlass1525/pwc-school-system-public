<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class EdtrHoliday extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['holiday_date', 'name', 'group_id', 'restrict_dtr'];

    protected function casts(): array
    {
        return ['holiday_date' => 'date', 'restrict_dtr' => 'boolean'];
    }

    protected function holidayDate(): Attribute
    {
        return Attribute::set(fn (mixed $date): string => $this->asDateTime($date)->toDateString());
    }

    public function scopeForYear(Builder $query, int $year): Builder
    {
        return $query->whereBetween('holiday_date', ["{$year}-01-01", "{$year}-12-31"]);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(EdtrHolidayGroup::class, 'group_id');
    }
}
