<?php

use App\Http\Controllers\Marketplace\MarketMondayController;
use Illuminate\Support\Facades\Route;

Route::get('/mondays', [MarketMondayController::class, 'index'])->name('mondays');
Route::match(['get', 'post'], '/mondays/unsubscribe/{member}', [MarketMondayController::class, 'unsubscribe'])
    ->whereNumber('member')->middleware('signed')->name('mondays.unsubscribe');
