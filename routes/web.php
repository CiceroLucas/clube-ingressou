<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{AuthController, DashboardController, ReservationController, SubscriptionController, TicketController};

Route::get('/', [DashboardController::class, 'index'])->name('home');
Route::prefix('api')->middleware('throttle:120,1,api:')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'data']);
    Route::get('/sessions/{session}/seats', [DashboardController::class, 'seats']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1,auth-login:');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1,auth-register:');
    Route::middleware('auth')->group(function () {
        Route::post('/snacks/quote', [\App\Http\Controllers\ConcessionController::class, 'quote']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/subscription/checkout', [SubscriptionController::class, 'checkout']);
        Route::post('/subscription/portal', [SubscriptionController::class, 'portal']);
        Route::post('/subscription/change', [SubscriptionController::class, 'change']);
        Route::post('/sessions/{session}/hold', [ReservationController::class, 'hold']);
        Route::delete('/sessions/{session}/hold', [ReservationController::class, 'release']);
        Route::post('/sessions/{session}/orders', [ReservationController::class, 'store']);
        Route::get('/orders/{order}', [ReservationController::class, 'show']);
        Route::post('/orders/{order}/pay', [ReservationController::class, 'pay']);
        Route::delete('/orders/{order}', [ReservationController::class, 'cancel']);
        Route::post('/tickets/check-in', [TicketController::class, 'checkIn']);
        Route::post('/coupons/redeem', [TicketController::class, 'redeemCoupon']);
    });
});
