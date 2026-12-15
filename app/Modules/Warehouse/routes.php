<?php

use App\Field\Http\Middleware\EnsureIdempotentRequest;
use App\Modules\Warehouse\Http\Controllers\BlindCountController;
use App\Modules\Warehouse\Http\Controllers\FieldGateOutController;
use App\Modules\Warehouse\Http\Controllers\FieldPickListController;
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

        Route::get('/gate-passes/{passOrQr}', [FieldGateOutController::class, 'show'])
            ->name('gate-passes.show');

        Route::post('/gate-passes/{passOrQr}/inspection', [FieldGateOutController::class, 'inspect'])
            ->name('gate-passes.inspect');

        Route::post('/gate-passes/{passOrQr}/gate-out', [FieldGateOutController::class, 'gateOut'])
            ->middleware(EnsureIdempotentRequest::class.':warehouse.gate.out')
            ->name('gate-passes.gate-out');

        Route::get('/pick-lists', [FieldPickListController::class, 'index'])
            ->name('pick-lists.index');

        Route::post('/pick-lists/{pickListId}/pick', [FieldPickListController::class, 'submitPick'])
            ->middleware(EnsureIdempotentRequest::class.':warehouse.pick.submit')
            ->name('pick-lists.pick');

        Route::post('/pick-lists/{pickListId}/verify', [FieldPickListController::class, 'verifyPick'])
            ->middleware(EnsureIdempotentRequest::class.':warehouse.pick.verify')
            ->name('pick-lists.verify');

        Route::post('/pick-lists/{pickListId}/load', [FieldPickListController::class, 'markLoaded'])
            ->middleware(EnsureIdempotentRequest::class.':warehouse.pick.load')
            ->name('pick-lists.load');
    });
