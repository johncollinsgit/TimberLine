<?php

use App\Http\Controllers\Marketplace\WholesaleController;
use App\Http\Middleware\MarketplaceAppHost;
use App\Http\Middleware\MarketplacePublicHost;
use Illuminate\Support\Facades\Route;

if (config('marketplace.host')) {
    Route::domain(config('marketplace.host'))->middleware(MarketplacePublicHost::class)->name('marketplace.public.maker.')->group(function () {
        Route::get('/maker/{id}/wholesale', [WholesaleController::class, 'maker'])->whereNumber('id')->name('wholesale');
        Route::post('/maker/{id}/wholesale', [WholesaleController::class, 'supplier'])->whereNumber('id')->middleware('throttle:20,1,mm-wholesale')->name('wholesale.update');
    });
}

Route::middleware(['auth', MarketplaceAppHost::class.':operator'])->prefix('marketplace/operations')->name('marketplace.operator.')->group(function () {
    Route::get('/wholesale', [WholesaleController::class, 'hq'])->name('wholesale');
    Route::post('/wholesale/{id}', [WholesaleController::class, 'operator'])->whereNumber('id')->name('wholesale.update');
});
