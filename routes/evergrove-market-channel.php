<?php

use App\Http\Controllers\Marketplace\EvergroveChannelController;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

Route::prefix('/integrations/markets-and-makers/channel')->name('evergrove-market-channel.')->controller(EvergroveChannelController::class)->group(function (): void {
    Route::get('/', 'home')->name('home');
    Route::post('/connect', 'connect')->withoutMiddleware(VerifyCsrfToken::class)->middleware('throttle:12,1,evergrove-market-connect')->name('connect');
    Route::post('/webhooks', 'webhook')->withoutMiddleware(VerifyCsrfToken::class)->name('webhook');
});
