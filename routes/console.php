<?php

use App\Modules\Purchasing\Jobs\NotifyExpiringClaimsJob;
use App\Modules\Receiving\Jobs\NotifyOverdueGrnsJob;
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

if (app()->environment('local') && class_exists(TelescopeServiceProvider::class)) {
    Schedule::command('telescope:prune --hours=48')->daily();
}
