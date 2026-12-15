<?php

use App\Modules\Fleet\Http\Controllers\FieldFleetController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/field/v1/fleet')
    ->middleware(['api', 'auth:sanctum'])
    ->name('api.field.v1.fleet.')
    ->group(function (): void {
        Route::post('/pre-trip-inspection', [FieldFleetController::class, 'submitPreTripInspection'])->name('pre_trip_inspection');
        Route::post('/fuel-logs', [FieldFleetController::class, 'recordFuelLog'])->name('fuel_logs');
    });
