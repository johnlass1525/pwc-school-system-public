<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Accounting\Enums\AdjustmentType;
use App\Modules\Accounting\Enums\DiscountBasis;
use App\Modules\Accounting\Policies\FeesPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/**
 * A fee adjustment type: a discount or scholarship given as a percent (e.g. "100% Personnel Tuition Privilege",
 * 100% of tuition) or a fixed amount (e.g. "Early Bird Discount", Php 250), on tuition / misc / other charges.
 */
#[UsePolicy(FeesPolicy::class)]
class EducationalAssistance extends Model implements AuditableContract
{
    use Auditable, SoftDeletes;

    protected $fillable = ['name', 'sub_assistance', 'type', 'percent', 'fixed_amount', 'basis', 'all_semesters', 'is_active'];

    protected function casts(): array
    {
        return [
            'type' => AdjustmentType::class,
            'basis' => DiscountBasis::class,
            'percent' => 'decimal:4',
            'fixed_amount' => 'decimal:2',
            'all_semesters' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function isFixed(): bool
    {
        return $this->fixed_amount !== null && (float) $this->fixed_amount > 0;
    }

    /** "10.00 %" or "Php 250.00" */
    public function discountLabel(): string
    {
        return $this->isFixed() ? 'Php '.number_format((float) $this->fixed_amount, 2) : number_format((float) $this->percent, 2).' %';
    }

    /** "Early Bird Discount (Php 250.00 on tuition fee)" */
    public function label(): string
    {
        return $this->name.($this->sub_assistance ? " · {$this->sub_assistance}" : '')
            .' ('.$this->discountLabel().' on '.mb_strtolower($this->basis->getLabel()).')';
    }
}
