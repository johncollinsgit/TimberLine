<?php

use App\Http\Controllers\Marketplace\EventPickupController;
use App\Http\Controllers\Marketplace\EventPickupResolutionController;
use Illuminate\Support\Facades\Route;

Route::post('/organizer/markets/{market}/pickup', [EventPickupController::class, 'program'])->whereNumber('market')->name('pickup.program');
Route::get('/maker/{makerId}/event-pickup', [EventPickupController::class, 'maker'])->whereNumber('makerId')->name('pickup.maker');
Route::post('/maker/{makerId}/event-pickup/policy', [EventPickupController::class, 'policy'])->whereNumber('makerId')->middleware('throttle:15,1')->name('pickup.policy');
Route::post('/maker/{makerId}/event-pickup/offers', [EventPickupController::class, 'offer'])->whereNumber('makerId')->name('pickup.offer');
Route::post('/maker/{makerId}/event-pickup/requests/{askId}', [EventPickupController::class, 'decide'])->whereNumber(['makerId', 'askId'])->name('pickup.decide');
Route::post('/maker/{makerId}/event-pickup/{line}/return-stock', [EventPickupController::class, 'returnStock'])->whereNumber(['makerId', 'line'])->name('pickup.return-stock');
Route::get('/account/pickup-requests', [EventPickupController::class, 'index'])->name('pickup.asks');
Route::post('/event-pickup/{offerId}/ask', [EventPickupController::class, 'ask'])->whereNumber('offerId')->middleware('throttle:12,60,mm-pickup-ask')->name('pickup.ask');

Route::post('/account/event-pickup/{line}/refund', [EventPickupResolutionController::class, 'refund'])->whereNumber('line')->middleware('throttle:20,1')->name('pickup.cancelled-refund');
Route::post('/account/event-pickup/{line}/options', [EventPickupResolutionController::class, 'choose'])->whereNumber('line')->name('pickup.options');
Route::post('/account/event-pickup/{line}/confirm', [EventPickupResolutionController::class, 'accept'])->whereNumber('line')->middleware('throttle:20,1')->name('pickup.confirm');
Route::post('/maker/{makerId}/event-pickup/{line}/alternative', [EventPickupResolutionController::class, 'propose'])->whereNumber(['makerId', 'line'])->name('pickup.alternative');
Route::post('/maker/{makerId}/event-pickup/{line}/remedy', [EventPickupResolutionController::class, 'remedy'])->whereNumber(['makerId', 'line'])->name('pickup.remedy');
