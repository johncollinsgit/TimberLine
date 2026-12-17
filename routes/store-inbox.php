<?php

use App\Http\Controllers\WebsiteInboxController;
use Illuminate\Support\Facades\Route;

Route::get('/inbox', [WebsiteInboxController::class, 'index'])->name('inbox.index');
Route::patch('/inbox/{source}/{id}', [WebsiteInboxController::class, 'update'])
    ->whereIn('source', ['form', 'order'])->whereNumber('id')->name('inbox.update');
Route::post('/inbox/{submission}/reply', [WebsiteInboxController::class, 'reply'])
    ->whereNumber('submission')->middleware('throttle:10,1,store-inbox-send:')->name('inbox.reply');
Route::post('/inbox/{submission}/reply/review', [WebsiteInboxController::class, 'review'])
    ->whereNumber('submission')->middleware('throttle:10,1,store-inbox-review:')->name('inbox.review');
Route::post('/customers/{customer}/link', [WebsiteInboxController::class, 'link'])
    ->whereNumber('customer')->name('customers.link');
