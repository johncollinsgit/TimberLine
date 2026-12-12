<?php

use App\Http\Controllers\Marketplace\MarketDemoController;
use App\Http\Controllers\Marketplace\SoapDemoController;
use Illuminate\Support\Facades\Route;

Route::get('/demo/soap', SoapDemoController::class)->name('demo.soap');
Route::get('/demo/market', MarketDemoController::class)->name('demo.market');
