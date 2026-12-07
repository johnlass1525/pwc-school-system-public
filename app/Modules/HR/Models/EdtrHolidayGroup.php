<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class EdtrHolidayGroup extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['name'];

    public function holidays(): HasMany
    {
        return $this->hasMany(EdtrHoliday::class, 'group_id');
    }
}
