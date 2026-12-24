<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Finance\Controllers\PaymobController;

// مسارات Finance فقط؛ الأسماء والروابط العامة محفوظة للتوافق مع العملاء.
Route::prefix('v1/resident')->middleware(['auth:sanctum', 'resident'])->group(function () {
    Route::get('/association', [\App\Modules\Finance\Controllers\Api\AssociationController::class, 'association']);
     Route::post('/bookings/{booking}/pay', [PaymobController::class, 'pay']);
    Route::post('/bookings/{booking}/additional-work/{work}/pay', [PaymobController::class, 'payAdditionalWork'])->whereNumber(['booking', 'work']);
    Route::post('/emergency-requests/{emergency_request_id}/pay', [PaymobController::class, 'payEmergency'])->whereNumber('emergency');
    Route::get('/payments/{payment}', [PaymobController::class, 'show']);
    Route::get('/payment-methods', [PaymobController::class, 'methods']);

});

Route::post('payments/paymob/webhook', [PaymobController::class, 'webhook'])->name('paymob.webhook');
Route::get('payments/paymob/return', [PaymobController::class, 'return'])->name('paymob.return');
