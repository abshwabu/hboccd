<?php

use App\Field\Http\Middleware\EnsureIdempotentRequest;
use App\Modules\Receiving\Http\Controllers\GateLogController;
use App\Modules\Receiving\Http\Controllers\GoodsReceiptController;
use App\Modules\Receiving\Http\Controllers\PutawayController;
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

        Route::get('/goods-receipts', [GoodsReceiptController::class, 'index'])
            ->name('goods-receipts.index');

        Route::post('/goods-receipts', [GoodsReceiptController::class, 'store'])
            ->middleware(EnsureIdempotentRequest::class.':receiving.grn.create')
            ->name('goods-receipts.store');

        Route::get('/goods-receipts/{grnId}/blind-count', [GoodsReceiptController::class, 'blindCount'])
            ->name('goods-receipts.blind-count');

        Route::post('/goods-receipts/{grnId}/blind-count', [GoodsReceiptController::class, 'saveBlindCount'])
            ->middleware(EnsureIdempotentRequest::class.':receiving.grn.blind_count')
            ->name('goods-receipts.blind-count.save');

        Route::post('/goods-receipts/{grnId}/lines/{lineId}/photos', [GoodsReceiptController::class, 'uploadLinePhoto'])
            ->name('goods-receipts.lines.photos');

        Route::get('/goods-receipts/{grnId}/comparison', [GoodsReceiptController::class, 'comparison'])
            ->name('goods-receipts.comparison');

        Route::get('/putaway-tasks', [PutawayController::class, 'index'])
            ->name('putaway-tasks.index');

        Route::post('/putaway-tasks/{taskId}/confirm', [PutawayController::class, 'confirm'])
            ->middleware(EnsureIdempotentRequest::class.':receiving.putaway.confirm')
            ->name('putaway-tasks.confirm');
    });
