<?php

use Illuminate\Support\Facades\Route;

// مسارات Notifications فقط؛ الأسماء والروابط العامة محفوظة للتوافق مع العملاء.
Route::prefix('v1/resident')->middleware(['auth:sanctum', 'resident'])->group(function () {
    Route::get('/notifications', [\App\Modules\Notifications\Controllers\Api\NotificationController::class, 'notifications']);
    Route::put('/notifications/{notificationId}/read', [\App\Modules\Notifications\Controllers\Api\NotificationController::class, 'markNotificationRead']);
});

Route::prefix('v1/technician')->middleware(['auth:sanctum', 'technician'])->group(function () {
    Route::get('/notifications', [\App\Modules\Notifications\Controllers\Api\TechnicianNotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [\App\Modules\Notifications\Controllers\Api\TechnicianNotificationController::class, 'unreadCount']);
    Route::put('/notifications/read-all', [\App\Modules\Notifications\Controllers\Api\TechnicianNotificationController::class, 'markAllRead']);
    Route::post('/notifications/read-all', [\App\Modules\Notifications\Controllers\Api\TechnicianNotificationController::class, 'markAllRead']);
    Route::put('/notifications/{notificationId}/read', [\App\Modules\Notifications\Controllers\Api\TechnicianNotificationController::class, 'markRead'])->whereNumber('notificationId');
    Route::post('/notifications/{notificationId}/read', [\App\Modules\Notifications\Controllers\Api\TechnicianNotificationController::class, 'markRead'])->whereNumber('notificationId');
});
