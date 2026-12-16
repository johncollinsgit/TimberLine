<?php

use App\Http\Controllers\Marketplace\MarketBannerController;
use App\Http\Middleware\MarketplaceAppHost;
use App\Http\Middleware\MarketplacePublicHost;
use Illuminate\Support\Facades\Route;

if (config('marketplace.host')) {
    Route::domain(config('marketplace.host'))->middleware(MarketplacePublicHost::class)
        ->get('/market-banners/{id}', MarketBannerController::class)->whereUuid('id')->name('marketplace.public.banner');
}

Route::get('/marketplace/operations/market-banners/{id}', MarketBannerController::class)
    ->middleware(['auth', MarketplaceAppHost::class.':operator'])->whereUuid('id')->name('marketplace.operator.banner');
