<?php

use App\Http\Controllers\Marketplace\MarketController;
use Illuminate\Support\Facades\Route;

Route::post('/markets/venues/{venue}/follow', [MarketController::class, 'follow'])
    ->where('venue', '[a-z0-9-]+')->middleware('throttle:30,1,market-follow')->name('markets.follow');
