<?php

use App\Modules\Empties\Jobs\RunWeeklyEmptiesReconciliationJob;
use App\Modules\Hr\Jobs\SendMonthlyPayrollRemindersJob;
use App\Modules\Purchasing\Jobs\NotifyExpiringClaimsJob;
use App\Modules\Receiving\Jobs\NotifyOverdueGrnsJob;
use App\Modules\Sales\Jobs\NotifyUncollectedOrdersJob;
use App\Modules\Warehouse\Jobs\CheckMissingHousekeepingJob;
use App\Modules\Warehouse\Jobs\MoveExpiredStockToHoldJob;
use App\Modules\Warehouse\Jobs\NotifyDueInvestigationsJob;
use App\Modules\Warehouse\Jobs\RunScheduledCountPlannerJob;
use App\Modules\Warehouse\Jobs\RunWarehouseAlertsAndKpisJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Laravel\Telescope\TelescopeServiceProvider;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('queue:prune-batches --hours=48')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('model:prune')->daily();
Schedule::job(new NotifyExpiringClaimsJob)->dailyAt('08:00');
Schedule::job(new NotifyOverdueGrnsJob)->hourly();
Schedule::job(new RunScheduledCountPlannerJob('daily_spot'))->dailyAt('06:00');
Schedule::job(new RunScheduledCountPlannerJob('weekly_section'))->weeklyOn(1, '06:15');
Schedule::job(new NotifyDueInvestigationsJob)->hourly();
Schedule::job(new MoveExpiredStockToHoldJob)->dailyAt('00:30');
Schedule::job(new RunWarehouseAlertsAndKpisJob('near_expiry'))->weeklyOn(1, '07:00');
Schedule::job(new RunWarehouseAlertsAndKpisJob('monthly_levels'))->monthlyOn(1, '07:30');
Schedule::job(new RunWarehouseAlertsAndKpisJob('monthly_kpis'))->monthlyOn(1, '08:00');
Schedule::job(new CheckMissingHousekeepingJob)->dailyAt('18:00');
Schedule::job(new RunWeeklyEmptiesReconciliationJob)->weeklyOn(1, '06:30');
Schedule::job(new NotifyUncollectedOrdersJob)->hourly();
Schedule::command('reports:deliver-scheduled')->hourly();
Schedule::command('ledger:verify')->dailyAt('02:00');
Schedule::job(new SendMonthlyPayrollRemindersJob)->everyFifteenMinutes();

if (app()->environment('local') && class_exists(TelescopeServiceProvider::class)) {
    Schedule::command('telescope:prune --hours=48')->daily();
}
