<?php

namespace App\Modules\Accounts\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class SystemParameter extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['screen', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }
}
