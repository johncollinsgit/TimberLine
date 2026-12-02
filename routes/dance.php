<?php

use App\Http\Controllers\Dance\DanceFamilySignInController;
use App\Http\Controllers\Dance\DanceRegistrationController;
use App\Http\Middleware\DanceStudioAccess;
use Illuminate\Support\Facades\Route;

Route::domain(DanceStudioAccess::HOST)->prefix('dance/api')->name('dance.api.')->group(function () {
    Route::get('availability', [DanceRegistrationController::class, 'availability'])
        ->middleware([DanceStudioAccess::class.':public', 'throttle:90,1'])->name('availability');
    Route::middleware([DanceStudioAccess::class, 'throttle:90,1'])->group(function () {
        Route::get('family', [DanceRegistrationController::class, 'family'])->name('family');
        Route::post('family', [DanceRegistrationController::class, 'register'])->name('family.register');
        Route::post('family/cart', [DanceRegistrationController::class, 'saveCart'])->name('family.cart');
        Route::post('family/checkout', [DanceRegistrationController::class, 'checkout'])->name('family.checkout');
        Route::post('family/{id}', [DanceRegistrationController::class, 'cancel'])->whereUuid('id')->name('family.cancel');
    });
    Route::middleware([DanceStudioAccess::class.':staff', 'throttle:90,1'])->prefix('studio')->name('studio.')->group(function () {
        Route::get('/', [DanceRegistrationController::class, 'roster'])->name('roster');
        Route::post('camps', [DanceRegistrationController::class, 'schedule'])->name('schedule');
        Route::post('{id}', [DanceRegistrationController::class, 'change'])->whereUuid('id')->name('update');
    });
});

Route::domain(DanceStudioAccess::HOST)->middleware(DanceStudioAccess::class.':public')
    ->prefix('family')->name('dance.auth.')->group(function () {
        Route::view('sign-in', 'dance.sign-in')->name('sign-in');
        Route::view('join', 'dance.join')->name('join');
        Route::post('join', [DanceFamilySignInController::class, 'send'])->middleware('throttle:10,1,dance-link-send:')->name('send');
        Route::get('activate/{token}', [DanceFamilySignInController::class, 'confirm'])
            ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:45,1,dance-link:')->name('activate');
        Route::post('activate/{token}', [DanceFamilySignInController::class, 'activate'])
            ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:45,1,dance-link:')->name('consume');
        Route::post('sign-out', [DanceFamilySignInController::class, 'logout'])->name('logout');
    });
