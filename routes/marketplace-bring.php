<?php

use App\Http\Controllers\Marketplace\BringShopController;
use Illuminate\Support\Facades\Route;

Route::post('/sell/website', [\App\Http\Controllers\Marketplace\MakerController::class, 'website'])
    ->middleware('throttle:8,1,mm-website-preview')->name('sell.website');

Route::controller(BringShopController::class)->prefix('/maker/{id}/bring')->whereNumber('id')->group(function (): void {
    Route::get('/', 'show')->name('bring');
    Route::get('/template.csv', 'template')->name('bring.template');
    Route::post('/preview', 'preview')->middleware('throttle:12,1,mm-bring-preview')->name('bring.preview');
    Route::post('/save', 'save')->middleware('throttle:100,1,mm-bring-save')->name('bring.save');
    Route::post('/confirm', 'confirm')->middleware('throttle:15,1,mm-bring-confirm')->name('bring.confirm');
    Route::post('/withdraw', 'withdraw')->middleware('throttle:15,1,mm-bring-withdraw')->name('bring.withdraw');
    Route::post('/discard', 'discard')->middleware('throttle:15,1,mm-bring-discard')->name('bring.discard');
});
