<?php

use App\Http\Controllers\AdController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\CitiesController;
use App\Http\Controllers\GeocodeController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Attempt limits — the limiters are defined in AppServiceProvider
Route::post('/register', [RegisterController::class, 'register'])->middleware('throttle:register');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login');
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:password-reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset');
Route::post('/email/verification-notification', [VerificationController::class, 'resend'])
    ->middleware('throttle:verification');

Route::get('/cities', [CitiesController::class, 'index']);
Route::get('/plans', [AdController::class, 'plans']);

Route::get('/ads/active', [AdController::class, 'active']);
Route::get('/ads/map', [AdController::class, 'map']);
Route::get('/ads/{ad}/public', [AdController::class, 'publicShow']);
Route::get('/ads/{ad}/calendar', [AdController::class, 'calendar']);
Route::post('/ads/{ad}/track', [AdController::class, 'track'])->middleware('throttle:track');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [LogoutController::class, 'logout']);
    Route::get('/user', [UserController::class, 'show']);
    Route::put('/user/locale', [UserController::class, 'updateLocale']);

    Route::get('/geocode', [GeocodeController::class, 'search'])->middleware('throttle:geocode');

    Route::get('/ads', [AdController::class, 'index']);
    Route::post('/ads', [AdController::class, 'store']);
    Route::get('/ads/{ad}', [AdController::class, 'show']);
    Route::put('/ads/{ad}', [AdController::class, 'update']);
    Route::delete('/ads/{ad}', [AdController::class, 'destroy']);
    Route::post('/ads/{ad}/pay', [AdController::class, 'pay']);
    Route::post('/ads/{ad}/activate-free', [AdController::class, 'activateFree']);
    Route::get('/ads/{ad}/stats', [AdController::class, 'stats']);

    Route::post('/ads/{ad}/media', [AdController::class, 'uploadMedia']);
    Route::delete('/ads/{ad}/media/{media}', [AdController::class, 'deleteMedia']);
    Route::get('/ads/{ad}/bookings', [AdController::class, 'ownerCalendar']);
    Route::post('/ads/{ad}/bookings', [AdController::class, 'toggleBooking']);

    // ─── Admin ────────────────────────────────────────────────────────
    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::get('/overview',        [AdminController::class, 'overview']);
        Route::get('/by-city',         [AdminController::class, 'byCity']);
        Route::get('/by-event-type',   [AdminController::class, 'byEventType']);
        Route::get('/top-users',       [AdminController::class, 'topUsers']);
        Route::get('/users/{user}',    [AdminController::class, 'userDetail']);
        Route::post('/users/{user}/block',   [AdminController::class, 'blockUser']);
        Route::post('/users/{user}/unblock', [AdminController::class, 'unblockUser']);
        Route::get('/top-ads',         [AdminController::class, 'topAds']);
        Route::get('/payments',        [AdminController::class, 'recentPayments']);
        Route::get('/monthly-revenue', [AdminController::class, 'monthlyRevenue']);
        Route::get('/daily-views',     [AdminController::class, 'dailyViews']);
        Route::get('/ads/{ad}/stats',  [AdminController::class, 'adStats']);

        Route::get('/moderation',         [AdminController::class, 'moderationQueue']);
        Route::post('/ads/{ad}/approve',  [AdminController::class, 'approveAd']);
        Route::post('/ads/{ad}/reject',   [AdminController::class, 'rejectAd']);
    });
});
