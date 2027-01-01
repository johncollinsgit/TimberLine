<?php

use App\Http\Controllers\Marketplace\MakerEventDirectoryController;
use App\Http\Controllers\Marketplace\MakerMarketNotesController;
use App\Http\Controllers\Marketplace\MakerPlusBillingController;
use App\Http\Controllers\Marketplace\MakerPlusController;
use App\Http\Controllers\Marketplace\MakerPlusEntryController;
use App\Http\Controllers\Marketplace\MakerPlusFilmController;
use App\Http\Controllers\Marketplace\MakerPlusOrganizerInviteController;
use App\Http\Controllers\Marketplace\MakerPlusPlannerController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/marketplace-booth-kit.php';

Route::get('/maker-plus', [MakerPlusEntryController::class, 'show'])->name('plus.entry');
Route::post('/maker-plus/sign-in', [MakerPlusEntryController::class, 'signIn'])->name('plus.sign-in');
Route::get('/maker-plus/films', MakerPlusFilmController::class)->name('plus.films');
Route::get('/maker-plus/films/{film}/{asset}', MakerPlusFilmController::class)
    ->whereNumber('film')->whereIn('asset', ['video', 'poster', 'captions'])->name('plus.asset');
Route::post('/organizer/maker-plus-invite', MakerPlusOrganizerInviteController::class)
    ->middleware('throttle:15,1,mm-organizer-plus')->name('plus.organizer-invite');

Route::controller(MakerPlusController::class)->middleware('throttle:50,1,mm-event-alerts')->name('plus.')->group(function () {
    Route::get('/maker/{id}/event-directory', [MakerEventDirectoryController::class, 'index'])->whereNumber('id')->name('directory');
    Route::put('/maker/{id}/event-directory/{show}', [MakerEventDirectoryController::class, 'favorite'])
        ->whereNumber('id')->where('show', '[a-z0-9-]+')->name('directory.favorite');
    Route::put('/maker/{id}/event-directory/{show}/rating', [MakerEventDirectoryController::class, 'rate'])
        ->whereNumber('id')->where('show', '[a-z0-9-]+')->name('directory.rate');
    Route::post('/maker/{id}/plus/checkout', [MakerPlusBillingController::class, 'checkout'])->whereNumber('id')->name('checkout');
    Route::post('/maker/{id}/plus/portal', [MakerPlusBillingController::class, 'portal'])->whereNumber('id')->name('portal');
    Route::get('/maker/{id}/market-notes', [MakerMarketNotesController::class, 'index'])->whereNumber('id')->name('notes');
    Route::get('/maker/{id}/market-notes/mine', [MakerMarketNotesController::class, 'mine'])->whereNumber('id')->name('notes.mine');
    Route::match(['post', 'delete'], '/maker/{id}/market-notes/{market}', [MakerMarketNotesController::class, 'save'])
        ->whereNumber(['id', 'market'])->middleware('throttle:15,1,mm-market-notes')->name('notes.save');
    Route::post('/maker/{id}/opportunities/preferences', [MakerPlusPlannerController::class, 'preferences'])->whereNumber('id')->name('planner.preferences');
    Route::post('/maker/{id}/opportunities/{market}', [MakerPlusPlannerController::class, 'track'])->whereNumber(['id', 'market'])->name('planner.track');
    Route::get('/maker/{id}/opportunities/{market}/reminders.ics', [MakerPlusPlannerController::class, 'calendar'])->whereNumber(['id', 'market'])->name('planner.calendar');
    Route::post('/maker/{id}/plus-invitation', 'invite')->whereNumber('id')->name('invite');
    Route::get('/account/event-alerts', 'preferences')->name('preferences');
    Route::match(['post', 'delete'], '/account/event-alerts/makers/{maker}', 'subscribe')->whereNumber('maker')->name('subscribe');
    Route::match(['post', 'delete'], '/account/saved-events/{market}', 'event')->whereNumber('market')->name('event');
    Route::post('/account/event-alerts/work/{market}', 'workReminder')->whereNumber('market')->name('work-reminder');
    Route::post('/account/saved-events/{market}/updates', 'changes')->whereNumber('market')->name('changes');
    Route::match(['post', 'delete'], '/account/event-alerts/phone', 'phone')->name('phone');
    Route::post('/account/event-alerts/texts', 'texts')->name('texts');
    Route::match(['get', 'post'], '/event-alerts/unsubscribe/{member}', 'unsubscribe')->whereNumber('member')->middleware('signed')->name('unsubscribe');
    Route::get('/maker/{id}/upcoming-markets', 'workspace')->whereNumber('id')->name('workspace');
    Route::match(['post', 'delete'], '/maker/{id}/upcoming-markets/{market}', 'feature')->whereNumber(['id', 'market'])->name('feature');
});
