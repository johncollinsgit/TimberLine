<?php

use App\Http\Controllers\Marketplace\VideoCatalogController;
use App\Http\Controllers\Marketplace\WatchController;
use Illuminate\Support\Facades\Route;

Route::post('/watch/library', [WatchController::class, 'library'])->middleware('throttle:30,1,mm-watch-library')->name('watch.library');

Route::get('/maker/{id}/video-catalog', [VideoCatalogController::class, 'show'])->whereNumber('id')->name('maker.video-catalog');
Route::get('/maker/{id}/video-catalog/export', [VideoCatalogController::class, 'export'])->whereNumber('id')->name('maker.video-catalog.export');
Route::post('/maker/{id}/video-catalog/shopify', [VideoCatalogController::class, 'authorizeShopify'])->whereNumber('id')->middleware('throttle:10,1')->name('maker.video-catalog.start');
Route::get('/integrations/video-catalog/shopify/callback', [VideoCatalogController::class, 'callback'])->middleware('throttle:30,1')->name('maker.video-catalog.callback');
Route::post('/maker/{id}/video-catalog/{source}/variants', [VideoCatalogController::class, 'select'])->whereNumber(['id', 'source'])->middleware('throttle:60,1')->name('maker.video-catalog.select');
Route::delete('/maker/{id}/video-catalog/{source}', [VideoCatalogController::class, 'disconnect'])->whereNumber(['id', 'source'])->name('maker.video-catalog.disconnect');
