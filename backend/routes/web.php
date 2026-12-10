<?php

use App\Http\Controllers\Auth\VerificationController;
use Illuminate\Support\Facades\Route;

// Ovaj web route prima klik na link iz emaila i redirektuje na frontend.
// Bez 'signed' middleware-a: kontroler sam proverava potpis i istekao link
// preusmerava na frontend sa porukom, umesto sirove 403 greške.
Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])
    ->name('verification.verify');
