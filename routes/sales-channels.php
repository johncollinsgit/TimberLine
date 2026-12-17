<?php

use App\Http\Controllers\ShopifyChannelController;
use Illuminate\Support\Facades\Route;

Route::middleware(['tenant.access', 'module:additional_channels'])
    ->prefix('sales-channels/shopify')->name('shopify-channels.')
    ->controller(ShopifyChannelController::class)
    ->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/connect', 'connect')->middleware('throttle:15,1')->name('connect');
        Route::get('/callback', 'callback')->middleware('throttle:30,1')->name('callback');
        Route::post('/{connection}/test', 'test')->whereNumber('connection')->middleware('throttle:15,1')->name('test');
        Route::delete('/{connection}', 'disconnect')->whereNumber('connection')->name('disconnect');
    });
