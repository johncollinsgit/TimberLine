<?php

use App\Http\Controllers\Dance\DanceRegistrationController;
use App\Http\Middleware\DanceStudioAccess;
use Illuminate\Support\Facades\Route;

Route::domain(DanceStudioAccess::HOST)->prefix('dance/api')->name('dance.api.')->group(function () {
    Route::middleware([DanceStudioAccess::class, 'throttle:90,1'])->group(function () {
        Route::get('availability', [DanceRegistrationController::class, 'availability'])->name('availability');
        Route::get('family', [DanceRegistrationController::class, 'family'])->name('family');
        Route::post('family', [DanceRegistrationController::class, 'register'])->name('family.register');
        Route::post('family/{id}', [DanceRegistrationController::class, 'cancel'])->whereUuid('id')->name('family.cancel');
    });
    Route::middleware([DanceStudioAccess::class.':staff', 'throttle:90,1'])->prefix('studio')->name('studio.')->group(function () {
        Route::get('/', [DanceRegistrationController::class, 'roster'])->name('roster');
        Route::post('camps', [DanceRegistrationController::class, 'schedule'])->name('schedule');
        Route::post('families', [DanceRegistrationController::class, 'access'])->name('families');
        Route::post('{id}', [DanceRegistrationController::class, 'change'])->whereUuid('id')->name('update');
    });
});
