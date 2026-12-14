<?php

use App\Field\Http\Middleware\EnsureIdempotentRequest;
use App\Modules\Warehouse\Http\Controllers\BlindCountController;
use App\Modules\Warehouse\Http\Controllers\QuarantinePhotoController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/field/v1')
    ->middleware(['api', 'auth:sanctum'])
    ->name('api.field.v1.warehouse.')
    ->group(function (): void {
        Route::get('/count-sessions/{sessionId}/blind-sheet', [BlindCountController::class, 'blindSheet'])
            ->name('count-sessions.blind-sheet');

        Route::post('/count-sessions/{sessionId}/count1', [BlindCountController::class, 'submitCount1'])
            ->middleware(EnsureIdempotentRequest::class.':warehouse.count.count1')
            ->name('count-sessions.count1');

        Route::post('/count-sessions/{sessionId}/recount', [BlindCountController::class, 'submitRecount'])
            ->middleware(EnsureIdempotentRequest::class.':warehouse.count.recount')
            ->name('count-sessions.recount');

        Route::post('/quarantine-cases/{caseId}/photos', [QuarantinePhotoController::class, 'store'])
            ->name('quarantine-cases.photos');
    });
