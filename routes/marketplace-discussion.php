<?php

use App\Http\Controllers\Marketplace\MarketCancellationController;
use App\Http\Controllers\Marketplace\MarketDiscussionController;
use Illuminate\Support\Facades\Route;

Route::controller(MarketDiscussionController::class)->whereNumber('marketId')->group(function () {
    Route::get('/markets/{marketId}/questions/{audience}', 'show')
        ->whereIn('audience', ['public', 'vendors'])->name('market.questions');
    Route::post('/markets/{marketId}/questions/{audience}', 'post')
        ->whereIn('audience', ['public', 'vendors'])->middleware('throttle:18,1,mm-questions')->name('market.questions.post');
    Route::match(['get', 'post'], '/organizer/markets/{marketId}/weather', 'weather')
        ->middleware('throttle:24,1,mm-weather')->name('organizer.weather');
});

Route::get('/organizer/markets/{marketId}/cancel', [MarketCancellationController::class, 'show'])
    ->whereNumber('marketId')->name('organizer.cancel');
Route::post('/organizer/markets/{marketId}/cancel', [MarketCancellationController::class, 'confirm'])
    ->whereNumber('marketId')->middleware('throttle:8,1,mm-confirm-cancel')->name('organizer.cancel.confirm');
