<?php

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Models\Assessment;
use App\Modules\Accounting\Models\FeeAdjustment;
use App\Modules\Accounting\Models\Payment;
use App\Modules\Accounting\Models\PaymentLine;
use App\Modules\Accounting\Services\BooksPostingService;
use Illuminate\Database\Eloquent\Model;

/**
 * Posts to the books whenever an assessment, OR (or one of its lines) or fee adjustment is saved, deleted or restored
 * (BooksPostingService queues it until the transaction commits). Registered by AppServiceProvider.
 */
final class BooksEvents
{
    public static function register(): void
    {
        $queue = fn (Model $model) => app(BooksPostingService::class)->queue($model);

        foreach ([Assessment::class, Payment::class, PaymentLine::class, FeeAdjustment::class] as $model) {
            $model::saved($queue);
            $model::deleted($queue);
        }
        FeeAdjustment::restored($queue);
    }
}
