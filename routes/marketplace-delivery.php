<?php

use App\Http\Controllers\Marketplace\MakerDeliveryController;
use Illuminate\Support\Facades\Route;

Route::get('/maker/{id}/delivery', [MakerDeliveryController::class, 'show'])
    ->whereNumber('id')->name('maker.delivery');
Route::post('/maker/{id}/delivery', [MakerDeliveryController::class, 'save'])
    ->whereNumber('id')->middleware('throttle:60,1,mm-maker-delivery')->name('maker.delivery.save');
