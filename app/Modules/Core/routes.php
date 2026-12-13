<?php

use App\Modules\Core\Http\Controllers\BranchSwitchController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])->group(function (): void {
    Route::post('/admin/branch-context', [BranchSwitchController::class, 'switch'])
        ->name('core.branch-context.switch');
});
