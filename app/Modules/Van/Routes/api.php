<?php

use App\Modules\Van\Http\Controllers\FieldVanController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/field/v1/van')
    ->middleware(['api', 'auth:sanctum'])
    ->name('api.field.v1.van.')
    ->group(function (): void {
        Route::get('/trips', [FieldVanController::class, 'index'])->name('trips.index');
        Route::post('/trips/{tripId}/confirm-opening', [FieldVanController::class, 'confirmOpening'])->name('trips.confirm_opening');
        Route::post('/trips/{tripId}/breakage', [FieldVanController::class, 'recordBreakage'])->name('trips.breakage');
        Route::post('/trips/{tripId}/expense', [FieldVanController::class, 'recordExpense'])->name('trips.expense');
        Route::post('/trips/{tripId}/return-count', [FieldVanController::class, 'recordReturnCount'])->name('trips.return_count');
        Route::post('/trips/{tripId}/sign', [FieldVanController::class, 'sign'])->name('trips.sign');
    });
