<?php

use App\Http\Controllers\Marketplace\MarketController;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], '/Tr/admin/makers', [\App\Http\Controllers\Marketplace\TravelersRestRosterController::class, 'index'])
    ->middleware('throttle:60,1,tr-directory')->name('tr.roster');
Route::match(['get', 'post'], '/Tr/admin/design', [\App\Http\Controllers\Marketplace\MarketBrandController::class, 'travelersRest'])
    ->middleware('throttle:45,1,tr-venue-design')->name('tr.design');
Route::get('/markets/venues/{venue}/media', [\App\Http\Controllers\Marketplace\TravelersRestController::class, 'media'])
    ->where('venue', '[a-z0-9-]+')->name('markets.venue-media');
Route::get('/markets/{slug}/media', [\App\Http\Controllers\Marketplace\TravelersRestController::class, 'media'])
    ->name('markets.media');

Route::post('/markets/venues/{venue}/follow', [MarketController::class, 'follow'])
    ->where('venue', '[a-z0-9-]+')->middleware('throttle:30,1,market-follow')->name('markets.follow');
