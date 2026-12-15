<?php

namespace App\Modules\Reporting\Console;

use App\Modules\Reporting\Contracts\ReportSubscriptionServiceContract;
use Illuminate\Console\Command;

class RunScheduledReportsCommand extends Command
{
    protected $signature = 'reports:deliver-scheduled';

    protected $description = 'Run and email all due scheduled report subscriptions (daily, weekly, monthly).';

    public function handle(ReportSubscriptionServiceContract $subscriptions): int
    {
        $count = $subscriptions->runDue();
        $this->info("Delivered {$count} scheduled report(s).");

        return self::SUCCESS;
    }
}
