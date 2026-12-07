<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Policies\HrSetupPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UsePolicy(HrSetupPolicy::class)]
class LeaveType extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'annual_credits', 'is_paid'];

    protected function casts(): array
    {
        return [
            'annual_credits' => 'decimal:2',
            'is_paid' => 'boolean',
        ];
    }

    public function isUnlimited(): bool
    {
        return $this->annual_credits === null;
    }
}
