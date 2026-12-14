<?php

namespace App\Modules\Sales;

use App\Modules\Sales\Models\DayClosing;
use App\Modules\Sales\Models\GatePass;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\QueueTicket;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Policies\SalesPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(QueueTicket::class, SalesPolicy::class);
        Gate::policy(SalesOrder::class, SalesPolicy::class);
        Gate::policy(SalesInvoice::class, SalesPolicy::class);
        Gate::policy(Payment::class, SalesPolicy::class);
        Gate::policy(GatePass::class, SalesPolicy::class);
        Gate::policy(DayClosing::class, SalesPolicy::class);
    }
}
