<?php

use Illuminate\Support\Facades\Route;

// مسارات Bookings فقط؛ الأسماء والروابط العامة محفوظة للتوافق مع العملاء.
Route::prefix('v1/resident')->middleware(['auth:sanctum', 'resident'])->group(function () {
    Route::get('/booking-statuses', [\App\Modules\Bookings\Controllers\Api\BookingController::class, 'statuses']);
    Route::get('/bookings', [\App\Modules\Bookings\Controllers\Api\BookingController::class, 'index']);
    Route::get('/bookings/{bookingId}', [\App\Modules\Bookings\Controllers\Api\BookingController::class, 'show'])->whereNumber('bookingId');
    Route::post('/bookings', [\App\Modules\Bookings\Controllers\Api\BookingController::class, 'store'])->middleware('throttle:20,1');
    Route::post('/bookings/{bookingId}/cancel', [\App\Modules\Bookings\Controllers\Api\BookingController::class, 'cancel'])->middleware('throttle:10,1');
    Route::get('/bookings/{bookingId}/rating', [\App\Modules\Bookings\Controllers\Api\BookingRatingController::class, 'show'])->whereNumber('bookingId');
    Route::post('/bookings/{bookingId}/rating', [\App\Modules\Bookings\Controllers\Api\BookingRatingController::class, 'rateBooking'])->whereNumber('bookingId');
    Route::get('/additional-work', [\App\Modules\Bookings\Controllers\Api\BookingController::class, 'allAdditionalWorks']);
    Route::get('/bookings/{bookingId}/additional-work', [\App\Modules\Bookings\Controllers\Api\BookingController::class, 'additionalWorks'])->whereNumber('bookingId');
    Route::post('/bookings/{bookingId}/additional-work/{workId}/approve', [\App\Modules\Bookings\Controllers\Api\BookingController::class, 'approveAdditionalWork'])->whereNumber(['bookingId', 'workId']);
    Route::post('/bookings/{bookingId}/additional-work/{workId}/reject', [\App\Modules\Bookings\Controllers\Api\BookingController::class, 'rejectAdditionalWork'])->whereNumber(['bookingId', 'workId']);
    Route::get('/service-providers', [\App\Modules\Bookings\Controllers\Api\BookingController::class, 'providers']);
});

// مسارات الفني - إدارة طلبات الصيانة والحالات
Route::prefix('v1/technician')->middleware(['auth:sanctum', 'technician'])->group(function () {
    Route::get('/statuses', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'statuses']);
    Route::get('/order-statuses', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'statuses']);
    Route::get('/orders', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'index']);
    Route::get('/orders/{bookingId}', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'show'])->whereNumber('bookingId');
    Route::post('/orders/{bookingId}/accept', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'acceptOrder'])->whereNumber('bookingId');
    Route::post('/orders/{bookingId}/decline', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'declineOrder'])->whereNumber('bookingId');
    Route::post('/orders/{bookingId}/reject', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'declineOrder'])->whereNumber('bookingId');
    Route::post('/orders/{bookingId}/start', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'startOrder'])->whereNumber('bookingId');
    Route::post('/orders/{bookingId}/send-otp', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'sendOtp'])->whereNumber('bookingId')->middleware('throttle:10,1');
    Route::post('/orders/{bookingId}/finish', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'confirmOrder'])->whereNumber('bookingId');
    Route::post('/orders/{bookingId}/confirm', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'confirmOrder'])->whereNumber('bookingId');
    Route::post('/orders/{bookingId}/complete', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'confirmOrder'])->whereNumber('bookingId');
    Route::put('/orders/{bookingId}/status', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'updateStatus'])->whereNumber('bookingId');
    Route::post('/orders/{bookingId}/status', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'updateStatus'])->whereNumber('bookingId');
    Route::get('/additional-work', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'allAdditionalWorks']);
    Route::get('/orders/{bookingId}/additional-work', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'additionalWorks'])->whereNumber('bookingId');
    Route::post('/orders/{bookingId}/additional-work', [\App\Modules\Bookings\Controllers\Api\TechnicianBookingController::class, 'requestAdditionalWork'])->whereNumber('bookingId');
});
