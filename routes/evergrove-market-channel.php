<?php

use App\Http\Controllers\Marketplace\EvergroveChannelController;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

Route::prefix('/integrations/markets-and-makers/channel')->name('evergrove-market-channel.')->controller(EvergroveChannelController::class)->group(function (): void {
    Route::get('/', 'home')->name('home');
    Route::post('/sign-in', 'signIn')->withoutMiddleware(VerifyCsrfToken::class)->middleware('throttle:10,1,mm-channel-login')->name('sign-in');
    Route::post('/start', 'start')->withoutMiddleware(VerifyCsrfToken::class)->middleware('throttle:12,1,mm-direct-start')->name('start');
    Route::post('/publication', 'publication')->withoutMiddleware(VerifyCsrfToken::class)->middleware('throttle:30,1,mm-channel-publication')->name('publication');
    Route::post('/connect', 'connect')->withoutMiddleware(VerifyCsrfToken::class)->middleware('throttle:12,1,evergrove-market-connect')->name('connect');
    Route::post('/webhooks', 'webhook')->withoutMiddleware(VerifyCsrfToken::class)->name('webhook');
});

if (config('marketplace.host')) {
    Route::domain(config('marketplace.host'))->middleware([\App\Http\Middleware\MarketplacePublicHost::class, 'throttle:8,1,mm-channel-prepare'])
        ->post('/maker/{id}/store-catalog/channel', [EvergroveChannelController::class, 'prepare'])->whereNumber('id')->name('marketplace.public.channel.prepare');
}
