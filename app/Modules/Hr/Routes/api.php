<?php

use App\Modules\Hr\Http\Controllers\FieldPayslipController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/field/v1/hr')
    ->middleware(['api', 'auth:sanctum'])
    ->name('api.field.v1.hr.')
    ->group(function (): void {
        Route::get('/my-payslips', [FieldPayslipController::class, 'myPayslips'])->name('my_payslips');
    });
