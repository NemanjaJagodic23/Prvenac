<?php

use App\Http\Controllers\Auth\VerificationController;
use Illuminate\Support\Facades\Route;

// Ovaj web route prima klik na link iz emaila i redirektuje na frontend
Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])
    ->middleware('signed')
    ->name('verification.verify');
