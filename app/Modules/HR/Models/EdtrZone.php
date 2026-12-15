<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class EdtrZone extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['name', 'location', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public static function localKioskZoneId(): ?int
    {
        $assigned = EdtrSetting::valuesFor('kiosk-zone')['edtr_zone_id'] ?? null;

        return $assigned === null ? null : static::query()->whereKey($assigned)->where('is_active', true)->value('id');
    }
}
