<?php

use App\Http\Controllers\Marketplace\BringShopController;
use App\Http\Controllers\Marketplace\SquarespaceCatalogController;
use App\Http\Controllers\Marketplace\SquarespaceConnectController;
use Illuminate\Support\Facades\Route;

Route::post('/sell/website', [\App\Http\Controllers\Marketplace\MakerController::class, 'website'])
    ->middleware('throttle:8,1,mm-website-preview')->name('sell.website');

Route::get('/connect/squarespace/callback', [SquarespaceConnectController::class, 'callback'])
    ->middleware('throttle:30,1,mm-squarespace-return')->name('squarespace.callback');

Route::prefix('/maker/{id}/squarespace')->whereNumber('id')->name('maker.squarespace.')->group(function (): void {
    Route::post('/connect', [SquarespaceConnectController::class, 'connect'])->middleware('throttle:10,1,mm-squarespace-connect')->name('connect');
    Route::post('/disconnect', [SquarespaceConnectController::class, 'disconnect'])->middleware('throttle:10,1,mm-squarespace-disconnect')->name('disconnect');
    Route::get('/', [SquarespaceCatalogController::class, 'show'])->middleware('throttle:20,1,mm-squarespace-catalog')->name('catalog');
    Route::post('/import', [SquarespaceCatalogController::class, 'import'])->middleware('throttle:10,1,mm-squarespace-import')->name('import');
});

Route::controller(BringShopController::class)->prefix('/maker/{id}/bring')->whereNumber('id')->group(function (): void {
    Route::get('/', 'show')->name('bring');
    Route::get('/template.csv', 'template')->name('bring.template');
    Route::post('/preview', 'preview')->middleware('throttle:12,1,mm-bring-preview')->name('bring.preview');
    Route::post('/save', 'save')->middleware('throttle:100,1,mm-bring-save')->name('bring.save');
    Route::post('/confirm', 'confirm')->middleware('throttle:15,1,mm-bring-confirm')->name('bring.confirm');
    Route::post('/withdraw', 'withdraw')->middleware('throttle:15,1,mm-bring-withdraw')->name('bring.withdraw');
    Route::post('/discard', 'discard')->middleware('throttle:15,1,mm-bring-discard')->name('bring.discard');
});
