<?php

use App\Http\Controllers\Marketplace\MarketCoverController;
use App\Http\Controllers\Marketplace\OrganizerController;
use Illuminate\Support\Facades\Route;

Route::get('/event-covers/{marketId}/{version}/{size}.jpg', [MarketCoverController::class, 'show'])
    ->whereNumber('marketId')->whereUuid('version')->whereIn('size', ['card', 'hero'])->name('event-cover');

Route::prefix('organizer')->name('organizer.')->group(function (): void {
    Route::post('/markets/{marketId}/cover', [MarketCoverController::class, 'update'])
        ->whereNumber('marketId')->middleware('throttle:15,1')->name('cover');
    Route::post('/markets/{marketId}/instagram', [MarketCoverController::class, 'instagram'])
        ->whereNumber('marketId')->middleware('throttle:15,1')->name('instagram');
    Route::get('/', [OrganizerController::class, 'dashboard'])->name('dashboard');
    Route::get('/setup', [OrganizerController::class, 'setup'])->name('setup');
    Route::post('/setup', [OrganizerController::class, 'claim'])->middleware('throttle:8,60')->name('claim');
    Route::post('/date-requests', [\App\Http\Controllers\Marketplace\OrganizerDatesController::class, 'store'])->middleware('throttle:8,60')->name('dates.store');
    Route::post('/markets/{marketId}/makers', [OrganizerController::class, 'participant'])
        ->whereNumber('marketId')->middleware('throttle:60,1')->name('participants');
});
