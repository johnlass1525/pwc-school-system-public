<?php

namespace App\Modules\Accounting\Policies;

class PromissoryNotePolicy extends FeesPolicy
{
    protected string $change = 'fees.promissory';
}
