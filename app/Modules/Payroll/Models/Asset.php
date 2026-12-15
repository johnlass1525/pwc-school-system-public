<?php

namespace App\Modules\Payroll\Models;

use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\Employee;
use App\Modules\Payroll\Enums\AssetStatus;
use App\Modules\Registrar\Models\Room;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

class Asset extends Model implements AuditableContract
{
    use Auditable;

    protected $table = 'payroll_assets';

    protected $fillable = [
        'asset_tag', 'name', 'category', 'serial_number', 'acquired_on', 'acquisition_cost', 'status',
        'condition', 'room_id', 'department_id', 'custodian_id', 'notes',
    ];

    protected function casts(): array
    {
        return ['acquired_on' => 'date', 'acquisition_cost' => 'decimal:2', 'status' => AssetStatus::class];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'custodian_id')->withTrashed();
    }
}
