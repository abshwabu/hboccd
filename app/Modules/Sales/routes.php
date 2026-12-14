<?php

use App\Modules\Sales\Http\Controllers\FieldSalesOrderController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/field/v1')
    ->middleware(['api', 'auth:sanctum'])
    ->name('api.field.v1.sales.')
    ->group(function (): void {
        Route::post('/sales-orders', [FieldSalesOrderController::class, 'store'])
            ->middleware('idempotent')
            ->name('orders.store');
    });
