<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class EdtrSetting extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['section', 'values'];

    protected function casts(): array
    {
        return ['values' => 'array'];
    }

    public static function valuesFor(string $section): array
    {
        return static::query()->where('section', $section)->first()?->values ?? [];
    }
}
