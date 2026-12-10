<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Enums\PersonnelScreen;
use App\Modules\HR\Policies\HrSetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

#[UsePolicy(HrSetupPolicy::class)]
class EmployeePersonnelRecord extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['kind', 'title', 'recorded_on', 'details'];

    protected $hidden = ['title', 'details'];

    protected $auditExclude = ['title', 'details', 'recorded_on'];

    protected function casts(): array
    {
        return ['kind' => PersonnelScreen::class, 'title' => 'encrypted', 'recorded_on' => 'date', 'details' => 'encrypted:array'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}
