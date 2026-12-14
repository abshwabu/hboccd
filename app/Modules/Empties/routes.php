<?php

use App\Modules\Empties\Http\Controllers\FieldEmptiesReceiptController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/field/v1')
    ->middleware(['api', 'auth:sanctum'])
    ->name('api.field.v1.empties.')
    ->group(function (): void {
        Route::get('/empties-receipts', [FieldEmptiesReceiptController::class, 'index'])
            ->name('receipts.index');
        Route::post('/empties-receipts/{receiptId}/recount-sort', [FieldEmptiesReceiptController::class, 'recountAndSort'])
            ->middleware('idempotent')
            ->name('receipts.recount_sort');
        Route::post('/empties-receipts/{receiptId}/post', [FieldEmptiesReceiptController::class, 'post'])
            ->middleware('idempotent')
            ->name('receipts.post');
    });
