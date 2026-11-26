<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Policies\HrSetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UsePolicy(HrSetupPolicy::class)]
class Position extends Model
{
    use SoftDeletes;

    protected $fillable = ['title', 'department_id'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }
}
