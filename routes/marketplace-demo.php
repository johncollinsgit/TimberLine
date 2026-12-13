<?php

use App\Http\Controllers\Marketplace\MarketDemoController;
use App\Http\Controllers\Marketplace\SoapDemoController;
use App\Http\Controllers\Marketplace\TravelersRestDemoController;
use Illuminate\Support\Facades\Route;

Route::get('/demo/soap', SoapDemoController::class)->name('demo.soap');
Route::get('/demo/market', MarketDemoController::class)->name('demo.market');

Route::controller(TravelersRestDemoController::class)->prefix('trfm')->name('trfm.')->group(function () {
    Route::get('/', 'show')->name('show');
    Route::post('/', 'unlock')->middleware('throttle:8,1,trfm-unlock')->name('unlock');
    Route::post('/lock', 'lock')->name('lock');
});
