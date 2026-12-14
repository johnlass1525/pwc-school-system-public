<?php

namespace App\Console\Commands;

use App\Modules\Accounting\Services\BooksPostingService;
use App\Modules\Accounting\Services\FinancialReportService;
use Illuminate\Console\Command;

/**
 * Posts every assessment, OR and fee adjustment to the books, or corrects its entry (safe to re-run: unchanged
 * records are skipped). Used once after the books were added, and as a check.
 */
class SyncBooks extends Command
{
    protected $signature = 'pwc:sync-books';

    protected $description = 'Post existing assessments, ORs and fee adjustments to the general journal';

    public function handle(BooksPostingService $books, FinancialReportService $reports): int
    {
        $count = $books->syncAll();
        $trial = $reports->trialBalance(today()->toDateString());
        $this->info(sprintf('Checked %d assessments, %d ORs, %d fee adjustments. Trial balance: debit %s, credit %s.',
            $count['assessment'], $count['payment'], $count['fee_adjustment'], number_format($trial['debit'], 2), number_format($trial['credit'], 2)));

        return round($trial['debit'] - $trial['credit'], 2) == 0 ? self::SUCCESS : self::FAILURE;
    }
}
