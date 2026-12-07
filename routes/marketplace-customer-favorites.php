<?php

use App\Http\Controllers\Marketplace\CustomerFavoritesController;
use App\Http\Controllers\Marketplace\NotificationController;
use Illuminate\Support\Facades\Route;

Route::get('/account/favorites', [CustomerFavoritesController::class, 'index'])->name('account.favorites');
Route::get('/account/notifications', [NotificationController::class, 'index'])->name('account.notifications');
Route::post('/account/notifications/read', [NotificationController::class, 'read'])->name('account.notifications.read-all');
Route::post('/account/notifications/{key}/read', [NotificationController::class, 'read'])
    ->where('key', '[a-f0-9]{64}')->name('account.notifications.read');
Route::post('/products/{slug}/preferences/{kind}', [CustomerFavoritesController::class, 'preference'])
    ->whereIn('kind', ['liked', 'saved'])->middleware('throttle:90,1')->name('product.preference');
Route::post('/shop/goods/{makerSlug}/{productSlug}/save', [CustomerFavoritesController::class, 'referral'])
    ->middleware('throttle:90,1')->name('shop.referral.save');
Route::post('/makers/{slug}/top-eight', [CustomerFavoritesController::class, 'maker'])
    ->middleware('throttle:90,1')->name('account.top-eight.maker');
Route::post('/account/top-eight/sharing', [CustomerFavoritesController::class, 'share'])
    ->middleware('throttle:30,1')->name('account.top-eight.share');
Route::get('/top-eight/{key}', [CustomerFavoritesController::class, 'shared'])->whereUuid('key')->name('top-eight.shared');
