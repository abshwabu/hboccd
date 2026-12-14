<?php

namespace App\Modules\Receiving;

use App\Field\Services\FieldCommandRegistry;
use App\Modules\Purchasing\Contracts\GoodsReceivedLookup;
use App\Modules\Receiving\Contracts\ChecklistServiceContract;
use App\Modules\Receiving\Contracts\GateLogServiceContract;
use App\Modules\Receiving\Contracts\GoodsReceiptServiceContract;
use App\Modules\Receiving\Contracts\GrnPostingServiceContract;
use App\Modules\Receiving\Contracts\OperatorLicenceCheck;
use App\Modules\Receiving\Contracts\PutawaySuggesterContract;
use App\Modules\Receiving\Contracts\SignoffServiceContract;
use App\Modules\Receiving\Handlers\GateLogArriveCommandHandler;
use App\Modules\Receiving\Handlers\GrnBlindCountCommandHandler;
use App\Modules\Receiving\Models\ChecklistRun;
use App\Modules\Receiving\Models\ChecklistTemplate;
use App\Modules\Receiving\Models\GateLog;
use App\Modules\Receiving\Models\GoodsReceipt;
use App\Modules\Receiving\Models\PutawayTask;
use App\Modules\Receiving\Policies\ChecklistPolicy;
use App\Modules\Receiving\Policies\GateLogPolicy;
use App\Modules\Receiving\Policies\GoodsReceiptPolicy;
use App\Modules\Receiving\Services\ChecklistService;
use App\Modules\Receiving\Services\GateLogService;
use App\Modules\Receiving\Services\GoodsReceiptService;
use App\Modules\Receiving\Services\GrnPostingService;
use App\Modules\Receiving\Services\PermissiveOperatorLicenceCheck;
use App\Modules\Receiving\Services\PutawaySuggester;
use App\Modules\Receiving\Services\ReceivingGoodsReceivedLookup;
use App\Modules\Receiving\Services\SignoffService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ReceivingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChecklistService::class);
        $this->app->alias(ChecklistService::class, ChecklistServiceContract::class);

        $this->app->singleton(GateLogService::class);
        $this->app->alias(GateLogService::class, GateLogServiceContract::class);

        $this->app->singleton(GoodsReceiptService::class);
        $this->app->alias(GoodsReceiptService::class, GoodsReceiptServiceContract::class);

        $this->app->singleton(SignoffService::class);
        $this->app->alias(SignoffService::class, SignoffServiceContract::class);

        $this->app->singleton(GrnPostingService::class);
        $this->app->alias(GrnPostingService::class, GrnPostingServiceContract::class);

        $this->app->singleton(OperatorLicenceCheck::class, PermissiveOperatorLicenceCheck::class);
        $this->app->singleton(PutawaySuggester::class);
        $this->app->alias(PutawaySuggester::class, PutawaySuggesterContract::class);

        // Bind Purchasing's GoodsReceivedLookup contract to real posted GRN data
        $this->app->singleton(GoodsReceivedLookup::class, ReceivingGoodsReceivedLookup::class);
    }

    public function boot(): void
    {
        Gate::policy(ChecklistTemplate::class, ChecklistPolicy::class);
        Gate::policy(ChecklistRun::class, ChecklistPolicy::class);
        Gate::policy(GateLog::class, GateLogPolicy::class);
        Gate::policy(GoodsReceipt::class, GoodsReceiptPolicy::class);
        Gate::policy(PutawayTask::class, GoodsReceiptPolicy::class);

        if ($this->app->bound(FieldCommandRegistry::class)) {
            $registry = $this->app->make(FieldCommandRegistry::class);
            $registry->register('receiving.gate_log.arrive', $this->app->make(GateLogArriveCommandHandler::class));
            $registry->register('receiving.grn.blind_count', $this->app->make(GrnBlindCountCommandHandler::class));
        }
    }
}
