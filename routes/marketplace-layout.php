<?php

use App\Http\Controllers\Marketplace\MarketLayoutController;
use Illuminate\Support\Facades\Route;

Route::prefix('organizer/markets/{marketId}/layout')->whereNumber('marketId')->name('organizer.layout')
    ->controller(MarketLayoutController::class)->group(function (): void {
        Route::get('/', 'index')->name('');
        Route::post('/', 'save')->middleware('throttle:30,1,mm-map')->name('.save');
        Route::post('/assign', 'assign')->middleware('throttle:90,1,mm-place')->name('.assign');
        Route::post('/check-in', 'checkIn')->middleware('throttle:120,1,mm-arrive')->name('.check-in');
    });
