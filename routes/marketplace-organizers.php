<?php

use App\Http\Controllers\Marketplace\OrganizerController;
use Illuminate\Support\Facades\Route;

Route::prefix('organizer')->name('organizer.')->group(function (): void {
    Route::get('/', [OrganizerController::class, 'dashboard'])->name('dashboard');
    Route::get('/setup', [OrganizerController::class, 'setup'])->name('setup');
    Route::post('/setup', [OrganizerController::class, 'claim'])->middleware('throttle:8,60')->name('claim');
    Route::post('/markets/{marketId}/makers', [OrganizerController::class, 'participant'])
        ->whereNumber('marketId')->middleware('throttle:60,1')->name('participants');
});
