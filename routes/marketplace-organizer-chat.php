<?php

use App\Http\Controllers\Marketplace\MarketOrganizerChatController;
use Illuminate\Support\Facades\Route;

Route::controller(MarketOrganizerChatController::class)->group(function () {
    Route::get('/account/markets/{marketId}/contact', 'start')->whereNumber('marketId')->name('account.contact-organizer');
    Route::post('/account/markets/{marketId}/contact', 'send')->whereNumber('marketId')->middleware('throttle:24,1,mm-contact-organizer')->name('account.contact-organizer.send');
    Route::get('/account/market-messages/{threadId}', 'show')->whereNumber('threadId')->name('account.market-chat');
    Route::post('/account/market-messages/{threadId}', 'reply')->whereNumber('threadId')->middleware('throttle:24,1,mm-contact-organizer')->name('account.market-chat.reply');
});
