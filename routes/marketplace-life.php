<?php

use App\Http\Controllers\Marketplace\MarketLifeController;
use Illuminate\Support\Facades\Route;

Route::controller(MarketLifeController::class)->prefix('account/my-markets')->name('market-life.')
    ->middleware('throttle:30,1,mm-market-life')->group(function () {
        Route::post('/going/{marketId}', 'going')->whereNumber('marketId')->name('going');
        Route::post('/preferences', 'preferences')->name('preferences');
        Route::post('/save/{marketId}', 'save')->whereNumber('marketId')->name('save');
        Route::post('/follow/{makerId}', 'follow')->whereNumber('makerId')->name('follow');
        Route::post('/stamp', 'stamp')->name('stamp');
        Route::post('/perks/{campaignId}', 'claim')->whereNumber('campaignId')->name('claim');
    });

Route::post('/organizer/markets/{marketId}/perks/redeem', [MarketLifeController::class, 'redeem'])
    ->whereNumber('marketId')->middleware('throttle:15,1,mm-market-redeem')->name('organizer.perks.redeem');
