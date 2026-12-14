<?php
use Illuminate\Support\Facades\Route;

// Laravel يضيف /api مرة واحدة عبر bootstrap/app.php.
foreach (glob(app_path('Modules/*/Routes/api.php')) as $moduleRoutes) {
    require $moduleRoutes;
}
Route::get('/v1/health', fn () => response()->json(['status' => 'ok', 'app' => 'Rounder']));
 Route::get('/paymob-methods', [App\Http\Controllers\Api\PaymobController::class, 'paymobMethods']);
        Route::match(['get', 'post'], 'paymob-paid', [App\Http\Controllers\Api\PaymobController::class, 'createPaymentIntent']);
        Route::match(['get', 'post'], 'paymob-paid-confirmed', [App\Http\Controllers\Api\PaymobController::class, 'confirmedPaymentIntent']);