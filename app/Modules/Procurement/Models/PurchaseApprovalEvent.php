<?php

namespace App\Modules\Procurement\Models;

use App\Models\User;
use App\Modules\Procurement\Enums\PurchaseApprovalStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseApprovalEvent extends Model
{
    protected $fillable = ['stage', 'decision', 'actor_id', 'quotation_id', 'notes'];

    protected function casts(): array
    {
        return ['stage' => PurchaseApprovalStage::class];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
