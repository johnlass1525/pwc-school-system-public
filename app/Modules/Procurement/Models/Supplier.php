<?php

namespace App\Modules\Procurement\Models;

use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Supplier extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'procurement_suppliers';

    protected $fillable = ['code', 'name', 'contact_name', 'email', 'phone', 'address', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
