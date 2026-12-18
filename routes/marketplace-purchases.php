<?php

use App\Http\Controllers\Marketplace\OrderFeedbackController;
use App\Http\Controllers\Marketplace\PurchaseHistoryController;
use Illuminate\Support\Facades\Route;

Route::controller(PurchaseHistoryController::class)->group(function (): void {
    Route::get('/account/purchases', 'index')->name('purchases');
    Route::post('/account/purchases', 'claim')->middleware('throttle:6,30,mm-claim')->name('purchases.claim');
    Route::delete('/account/purchases/{uuid}', 'forget')->whereUuid('uuid')->name('purchases.forget');
    Route::get('/maker/{id}/receipts', 'requests')->whereNumber('id')->name('purchases.requests');
    Route::post('/maker/{id}/receipts/{uuid}', 'review')->whereNumber('id')->whereUuid('uuid')->middleware('throttle:40,1,mm-review-receipt')->name('purchases.review');
});

Route::match(['post', 'delete'], '/account/orders/{orderId}/feedback/{makerId}', OrderFeedbackController::class)
    ->whereNumber(['orderId', 'makerId'])->middleware('throttle:40,1,mm-order-feedback')->name('order.feedback');
