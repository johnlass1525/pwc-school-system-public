<?php

namespace App\Console\Commands;

use App\Modules\Accounts\Services\AccountActivity;
use Illuminate\Console\Command;

class PruneLoginActivity extends Command
{
    protected $signature = 'pwc:prune-login-activity';

    protected $description = 'Remove expired page visit and sign-in records';

    public function handle(AccountActivity $activity): int
    {
        ['page_visits' => $pageVisits, 'sign_ins' => $signIns] = $activity->pruneExpired();
        $this->info("Expired records removed ({$pageVisits} page visits, {$signIns} sign-ins).");

        return self::SUCCESS;
    }
}
