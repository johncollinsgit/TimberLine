<?php

use App\Http\Controllers\Marketplace\MakerPlusController;
use Illuminate\Support\Facades\Route;

Route::controller(MakerPlusController::class)->middleware('throttle:50,1,mm-event-alerts')->name('plus.')->group(function () {
    Route::get('/account/event-alerts', 'preferences')->name('preferences');
    Route::match(['post', 'delete'], '/account/event-alerts/makers/{maker}', 'subscribe')->whereNumber('maker')->name('subscribe');
    Route::match(['post', 'delete'], '/account/saved-events/{market}', 'event')->whereNumber('market')->name('event');
    Route::post('/account/saved-events/{market}/updates', 'changes')->whereNumber('market')->name('changes');
    Route::match(['post', 'delete'], '/account/event-alerts/phone', 'phone')->name('phone');
    Route::match(['get', 'post'], '/event-alerts/unsubscribe/{member}', 'unsubscribe')->whereNumber('member')->middleware('signed')->name('unsubscribe');
    Route::get('/maker/{id}/upcoming-markets', 'workspace')->whereNumber('id')->name('workspace');
    Route::match(['post', 'delete'], '/maker/{id}/upcoming-markets/{market}', 'feature')->whereNumber(['id', 'market'])->name('feature');
});
