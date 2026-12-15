<?php

namespace App\Modules\Credit\Console\Commands;

use App\Modules\Credit\Contracts\AgingStatementServiceContract;
use Illuminate\Console\Command;

class CreditRemindersCommand extends Command
{
    protected $signature = 'credit:send-reminders {--branch= : Restrict to a branch ID} {--notify-customers : Also trigger optional customer email/SMS reminders}';

    protected $description = 'Send scheduled overdue credit reminders to credit officers and optionally customers';

    public function handle(AgingStatementServiceContract $service): int
    {
        $branchOpt = $this->option('branch');
        $branchId = is_numeric($branchOpt) ? (int) $branchOpt : null;
        $notifyCustomers = (bool) $this->option('notify-customers');

        $result = $service->sendOverdueReminders($branchId, null, $notifyCustomers);

        $this->info("Reminders sent: {$result['overdue_customers']} overdue customer(s), {$result['officer_notifications']} officer notification(s).");

        return self::SUCCESS;
    }
}
