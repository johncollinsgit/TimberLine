<?php

use App\Http\Controllers\Marketplace\ProgramHqController;
use Illuminate\Support\Facades\Route;

Route::prefix('programs')->controller(ProgramHqController::class)->group(function (): void {
    Route::get('/', 'index')->name('programs');
    Route::post('pay-events', 'link')->middleware('throttle:20,1,mm-pay-event-link')->name('programs.link');
    Route::post('pay-events/{id}/revoke', 'revoke')->whereNumber('id')->middleware('throttle:20,1,mm-pay-event-revoke')->name('programs.revoke');
});
