<?php

use App\Field\Http\Controllers\FieldAttachmentController;
use App\Field\Http\Controllers\FieldAuthController;
use App\Field\Http\Controllers\FieldNotificationController;
use App\Field\Http\Controllers\FieldSyncController;
use App\Http\Controllers\HealthCheckController;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthCheckController::class)->name('api.health');

Route::prefix('field/v1')->name('api.field.v1.')->group(function (): void {
    Route::post('/auth/login', [FieldAuthController::class, 'login'])->name('auth.login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/auth/me', [FieldAuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [FieldAuthController::class, 'logout'])->name('auth.logout');
        Route::post('/sync', [FieldSyncController::class, 'sync'])->name('sync');
        Route::post('/attachments', [FieldAttachmentController::class, 'store'])->name('attachments.store');
        Route::get('/notifications', [FieldNotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/{id}/read', [FieldNotificationController::class, 'markRead'])->name('notifications.read');
    });
});
