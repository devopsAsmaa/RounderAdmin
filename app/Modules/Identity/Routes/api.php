<?php

use Illuminate\Support\Facades\Route;

// مسارات Identity فقط؛ الأسماء والروابط العامة محفوظة للتوافق مع العملاء.
Route::prefix('v1')->group(function () {
    Route::post('/auth/validate-mobile', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'validateMobile'])->middleware('throttle:15,1');
    Route::post('/auth/send-otp', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'sendOtp'])->middleware('throttle:5,1');
    Route::post('/auth/verify-otp', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
    Route::post('/auth/register', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('/auth/login', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'login'])->middleware('throttle:8,1');
    Route::post('/auth/social', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'socialLogin'])->middleware('throttle:8,1');
    Route::post('/auth/forgot-password', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/auth/reset-password', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
});
Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () {
    Route::get('/me', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'me']);
    Route::post('/auth/logout', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'logout']);
    Route::delete('/account', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'deleteAccount']);
    Route::post('/auth/delete-account', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'deleteAccount']);
});
Route::prefix('v1/resident')->middleware(['auth:sanctum', 'resident'])->group(function () {
    Route::get('/profile', [\App\Modules\Identity\Controllers\Api\ProfileController::class, 'profile']);
    Route::put('/profile', [\App\Modules\Identity\Controllers\Api\ProfileController::class, 'updateProfile']);
    Route::delete('/profile', [\App\Modules\Identity\Controllers\Api\ProfileController::class, 'deleteAccount']);
    Route::delete('/account', [\App\Modules\Identity\Controllers\Api\ProfileController::class, 'deleteAccount']);
    Route::put('/mobile', [\App\Modules\Identity\Controllers\Api\ProfileController::class, 'updateMobile'])
        ->middleware('throttle:5,1');
    Route::post('/device-token', [\App\Modules\Identity\Controllers\Api\AuthController::class, 'updateDeviceToken']);
   
});

// مسارات الفني - المصادقة والملف الشخصي
Route::prefix('v1/technician')->group(function () {
    Route::post('/auth/login', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/login', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/forgot-password', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('/auth/reset-password', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'resetPassword'])->middleware('throttle:10,1');
});
Route::prefix('v1/technician')->middleware(['auth:sanctum', 'technician'])->group(function () {
    Route::get('/profile', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'profile']);
    Route::get('/me', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'profile']);
    Route::get('/info', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'profile']);

    // حالة التوفر للفني (جاهز للخدمة / غير متاح / مشغول)
    Route::get('/profile/availability', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'getAvailability']);
    Route::post('/profile/availability', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'updateAvailability']);
    Route::put('/profile/availability', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'updateAvailability']);
    Route::patch('/profile/availability', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'updateAvailability']);

    Route::get('/availability', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'getAvailability']);
    Route::post('/availability', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'updateAvailability']);
    Route::put('/availability', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'updateAvailability']);
    Route::patch('/availability', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'updateAvailability']);

    Route::post('/device-token', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'updateDeviceToken']);
    Route::put('/device-token', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'updateDeviceToken']);
    Route::post('/fcm-token', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'updateDeviceToken']);
    Route::put('/fcm-token', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'updateDeviceToken']);

    Route::post('/location', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'location'])->middleware('throttle:30,1');

    Route::post('/auth/logout', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'logout']);
    Route::post('/logout', [\App\Modules\Identity\Controllers\Api\TechnicianAuthController::class, 'logout']);
});
