<?php

use App\Modules\Purchasing\Jobs\NotifyExpiringClaimsJob;
use App\Modules\Receiving\Jobs\NotifyOverdueGrnsJob;
use App\Modules\Warehouse\Jobs\RunScheduledCountPlannerJob;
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

if (app()->environment('local') && class_exists(TelescopeServiceProvider::class)) {
    Schedule::command('telescope:prune --hours=48')->daily();
}
