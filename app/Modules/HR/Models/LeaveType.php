<?php

namespace App\Modules\HR\Models;

use App\Modules\HR\Policies\HrSetupPolicy;
use App\Modules\Students\Enums\Sex;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[UsePolicy(HrSetupPolicy::class)]
class LeaveType extends Model
{
    use SoftDeletes;

    protected $fillable = ['code', 'name', 'annual_credits', 'is_paid', 'eligible_sex'];

    protected function casts(): array
    {
        return [
            'annual_credits' => 'decimal:2',
            'is_paid' => 'boolean',
            'eligible_sex' => Sex::class,
        ];
    }

    public function isUnlimited(): bool
    {
        return $this->annual_credits === null;
    }

    public function isAvailableTo(Employee $employee): bool
    {
        return $this->eligible_sex === null || $this->eligible_sex === $employee->sex;
    }

    public function scopeAvailableTo(Builder $query, Employee $employee): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query->whereNull('eligible_sex')
            ->orWhere('eligible_sex', $employee->sex));
    }
}
