<?php

use App\Http\Controllers\Marketplace\MemberSecurityController;
use Illuminate\Support\Facades\Route;

Route::prefix('account')->name('account.')->controller(MemberSecurityController::class)->group(function (): void {
    Route::get('challenge', 'challenge')->name('challenge');
    Route::post('challenge', 'verify')->middleware('throttle:15,1,mm-factor-challenge')->name('challenge.verify');
    Route::get('security', 'settings')->name('security');
    Route::middleware('throttle:15,1,mm-factor-settings')->group(function (): void {
        Route::post('security/enroll', 'start')->name('authenticator.start');
        Route::post('security/confirm', 'confirm')->name('authenticator.confirm');
        Route::post('security/recovery-codes', 'change')->name('recovery.replace');
        Route::post('security/disable', 'change')->name('authenticator.disable');
    });
});
