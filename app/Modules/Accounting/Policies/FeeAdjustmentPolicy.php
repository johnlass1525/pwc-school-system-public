<?php

namespace App\Modules\Accounting\Policies;

class FeeAdjustmentPolicy extends FeesPolicy
{
    protected string $change = 'fees.adjust';
}
