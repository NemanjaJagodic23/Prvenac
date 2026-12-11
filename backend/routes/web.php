<?php

use App\Http\Controllers\Auth\VerificationController;
use Illuminate\Support\Facades\Route;

// This web route receives the click on the email link and redirects to the frontend.
// No 'signed' middleware: the controller checks the signature itself and redirects an expired link
// to the frontend with a message, instead of a raw 403 error.
Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])
    ->name('verification.verify');
