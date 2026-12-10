<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Enums\EmploymentStatus;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class EmployeeRehire extends Model implements AuditableContract
{
    use Auditable;

    protected $fillable = ['employment_contract_id', 'separated_on', 'rehired_on', 'separation_status'];

    protected function casts(): array
    {
        return ['separated_on' => 'date', 'rehired_on' => 'date', 'separation_status' => EmploymentStatus::class];
    }
}
