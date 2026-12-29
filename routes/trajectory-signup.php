<?php

use App\Http\Controllers\Trajectory\SignupController;
use Illuminate\Support\Facades\Route;

Route::prefix('trajectory')->name('trajectory.')->group(function (): void {
    Route::get('/signup', [SignupController::class, 'show'])->middleware('guest')->name('signup');
    Route::post('/signup', [SignupController::class, 'store'])->middleware(['guest', 'throttle:5,1,trajectory-signup'])->name('signup.submit');
    Route::get('/verify/{id}/{hash}', [SignupController::class, 'verify'])->whereNumber('id')
        ->middleware(['signed', 'throttle:10,1,trajectory-verify'])->name('verify');
    Route::get('/manifest.webmanifest', [SignupController::class, 'manifest'])->name('manifest');

    Route::middleware('auth')->group(function (): void {
        Route::get('/start', [SignupController::class, 'start'])->name('start');
        Route::post('/start', [SignupController::class, 'setup'])->middleware('throttle:5,1,trajectory-setup')->name('setup');
        Route::post('/verify/resend', [SignupController::class, 'resend'])->middleware('throttle:3,1,trajectory-resend')->name('verify.resend');
    });
});
