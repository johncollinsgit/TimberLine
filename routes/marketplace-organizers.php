<?php

use App\Http\Controllers\Marketplace\MarketCoverController;
use App\Http\Controllers\Marketplace\OrganizerController;
use App\Http\Controllers\Marketplace\VendorDeskController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/marketplace-series.php';

Route::get('/event-covers/{marketId}/{version}/{size}.jpg', [MarketCoverController::class, 'show'])
    ->whereNumber('marketId')->whereUuid('version')->whereIn('size', ['card', 'hero'])->name('event-cover');

Route::get('/vendor-offer/{vendorId}', [VendorDeskController::class, 'show'])
    ->whereNumber('vendorId')->middleware('throttle:60,1,mm-vendor-view')->name('vendor.show');
Route::post('/vendor-offer/{vendorId}', [VendorDeskController::class, 'respond'])
    ->whereNumber('vendorId')->middleware('throttle:12,1,mm-vendor-respond')->name('vendor.respond');

Route::prefix('organizer')->name('organizer.')->group(function (): void {
    Route::match(['get', 'post'], '/markets/{marketId}/design', [\App\Http\Controllers\Marketplace\MarketBrandController::class, 'organizer'])
        ->whereNumber('marketId')->middleware('throttle:45,1,mm-market-design')->name('design');
    Route::post('/markets/{marketId}/cover', [MarketCoverController::class, 'update'])
        ->whereNumber('marketId')->middleware('throttle:15,1')->name('cover');
    Route::post('/markets/{marketId}/instagram', [MarketCoverController::class, 'instagram'])
        ->whereNumber('marketId')->middleware('throttle:15,1')->name('instagram');
    Route::get('/', [OrganizerController::class, 'dashboard'])->name('dashboard');
    Route::get('/markets/{marketId}/vendors', [VendorDeskController::class, 'index'])
        ->whereNumber('marketId')->name('vendors');
    Route::post('/markets/{marketId}/vendors/settings', [VendorDeskController::class, 'configure'])
        ->whereNumber('marketId')->middleware('throttle:30,1,mm-vendor-settings')->name('vendors.settings');
    Route::post('/markets/{marketId}/vendors', [VendorDeskController::class, 'invite'])
        ->whereNumber('marketId')->middleware('throttle:30,1,mm-vendor-invite')->name('vendors.invite');
    Route::post('/markets/{marketId}/vendors/{vendorId}', [VendorDeskController::class, 'update'])
        ->whereNumber(['marketId', 'vendorId'])->middleware('throttle:60,1,mm-vendor-desk')->name('vendors.update');
    Route::get('/setup', [OrganizerController::class, 'setup'])->name('setup');
    Route::post('/setup', [OrganizerController::class, 'claim'])->middleware('throttle:mm-organizer-claim')->name('claim');
    Route::post('/date-requests', [\App\Http\Controllers\Marketplace\OrganizerDatesController::class, 'store'])->middleware('throttle:mm-organizer-date')->name('dates.store');
    Route::post('/markets/{marketId}/makers', [OrganizerController::class, 'participant'])
        ->whereNumber('marketId')->middleware('throttle:60,1')->name('participants');
});
