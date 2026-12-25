<?php

use App\Http\Controllers\Marketplace\EventPickupReviewController;
use App\Http\Middleware\MarketplaceAppHost;
use App\Http\Middleware\MarketplacePublicHost;
use Illuminate\Support\Facades\Route;

if (config('marketplace.host')) {
    Route::domain(config('marketplace.host'))->middleware([MarketplacePublicHost::class, 'throttle:20,1,mm-pickup-review'])
        ->controller(EventPickupReviewController::class)->name('marketplace.public.pickup.')->group(function () {
            Route::post('/maker/{makerId}/event-pickup/{line}/work', 'work')->whereNumber(['makerId', 'line'])->name('work');
            Route::post('/maker/{makerId}/event-pickup/{line}/review', 'maker')->whereNumber(['makerId', 'line'])->name('review.maker');
            Route::post('/account/event-pickup/{line}/review', 'shopper')->whereNumber('line')->name('review.shopper');
        });
}

Route::middleware(['auth', MarketplaceAppHost::class.':operator'])->controller(EventPickupReviewController::class)
    ->prefix('marketplace/operations/event-pickup/disputes')->name('marketplace.operator.pickup.')->group(function () {
        Route::get('/', 'index')->name('disputes');
        Route::post('/{line}', 'decide')->whereNumber('line')->middleware('throttle:30,1,mm-pickup-decision')->name('decide');
    });
