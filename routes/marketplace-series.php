<?php

use App\Http\Controllers\Marketplace\MarketSeriesController;
use App\Http\Controllers\Marketplace\VendorDeskController;
use Illuminate\Support\Facades\Route;

Route::match(['get', 'post'], '/organizer/markets/{marketId}/policies', [MarketSeriesController::class, 'policies'])
    ->whereNumber('marketId')->middleware('throttle:60,1,mm-market-policies')->name('organizer.policies');
Route::post('/organizer/markets/{marketId}/vendors/{vendorId}/refunded', [VendorDeskController::class, 'refunded'])
    ->whereNumber(['marketId', 'vendorId'])->middleware('throttle:15,1,mm-vendor-refunded')->name('organizer.vendors.refunded');
