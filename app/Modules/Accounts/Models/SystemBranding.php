<?php

namespace App\Modules\Accounts\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class SystemBranding extends Model implements AuditableContract
{
    use Auditable;

    public const DIRECTORY = 'system-branding';

    protected $table = 'system_branding';

    protected $fillable = ['id', 'system_name', 'primary_color', 'accent_color', 'logo_path'];
}
