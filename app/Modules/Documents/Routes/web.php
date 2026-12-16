<?php

use App\Modules\Documents\Http\Controllers\DocumentResolveController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth'])
    ->get('/admin/documents/{type}/{id}', [DocumentResolveController::class, 'show'])
    ->whereNumber('id')
    ->name('documents.resolve');
