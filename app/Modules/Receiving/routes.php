<?php

use App\Field\Http\Middleware\EnsureIdempotentRequest;
use App\Modules\Receiving\Http\Controllers\GateLogController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/field/v1')
    ->middleware(['api', 'auth:sanctum'])
    ->name('api.field.v1.receiving.')
    ->group(function (): void {
        Route::get('/gate-logs', [GateLogController::class, 'index'])->name('gate-logs.index');

        Route::post('/gate-logs', [GateLogController::class, 'store'])
            ->middleware(EnsureIdempotentRequest::class.':receiving.gate_log.arrive')
            ->name('gate-logs.store');

        Route::post('/gate-logs/{gateLogId}/admit', [GateLogController::class, 'admit'])
            ->middleware(EnsureIdempotentRequest::class.':receiving.gate_log.admit')
            ->name('gate-logs.admit');

        Route::post('/gate-logs/{gateLogId}/release', [GateLogController::class, 'release'])
            ->middleware(EnsureIdempotentRequest::class.':receiving.gate_log.release')
            ->name('gate-logs.release');

        Route::post('/gate-logs/{gateLogId}/photos', [GateLogController::class, 'uploadPhoto'])
            ->name('gate-logs.photos');
    });
