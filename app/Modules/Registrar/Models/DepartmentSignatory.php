<?php

namespace App\Modules\Registrar\Models;

use App\Modules\Registrar\Enums\Department;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** Who signs a department's printed documents: its head (Principal / Dean) and its registrar. Audited. */
class DepartmentSignatory extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['department', 'head_title', 'head_name', 'registrar_name'];

    protected function casts(): array
    {
        return ['department' => Department::class];
    }
}
