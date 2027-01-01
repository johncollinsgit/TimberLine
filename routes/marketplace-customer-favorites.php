<?php

use App\Http\Controllers\Marketplace\CustomerFavoritesController;
use App\Http\Controllers\Marketplace\NotificationController;
use App\Services\Marketplace\CustomerFavorites;
use Illuminate\Support\Facades\Route;

Route::post('/shop/store/{selection}/save', [\App\Http\Controllers\Marketplace\SelectedCatalogController::class, 'save'])->whereNumber('selection')->middleware('throttle:90,1')->name('selected-catalog.save');
Route::post('/maker/{id}/selected-catalog/{selection}/fulfillment', [\App\Http\Controllers\Marketplace\SelectedCatalogController::class, 'enableOrders'])->whereNumber(['id', 'selection'])->middleware('throttle:12,1')->name('selected-catalog.fulfillment');
Route::get('/account/favorites', [CustomerFavoritesController::class, 'index'])->name('account.favorites');
Route::delete('/account/favorites/{kind}/{id}', [CustomerFavoritesController::class, 'removeSave'])
    ->whereIn('kind', CustomerFavorites::SAVED_KINDS)->where('id', '[1-9][0-9]{0,17}')
    ->middleware('throttle:90,1')->name('account.favorites.remove');
Route::get('/account/notifications', [NotificationController::class, 'index'])->name('account.notifications');
Route::get('/account/notifications/preferences', [NotificationController::class, 'preferences'])->name('account.notifications.preferences');
Route::get('/account/notifications/counts', [NotificationController::class, 'counts'])->middleware('throttle:60,1,mm-inbox-counts')->name('account.notifications.counts');
Route::post('/account/notifications/return-study', [NotificationController::class, 'study'])
    ->middleware('throttle:12,1,mm-return-study')->name('account.notifications.study');
Route::post('/account/notifications/activity-email', [NotificationController::class, 'activityEmail'])
    ->middleware('throttle:12,1,mm-activity-email')->name('account.notifications.activity-email');
Route::post('/account/notifications/video-alerts', [NotificationController::class, 'videoAlerts'])
    ->middleware('throttle:30,1')->name('account.notifications.video-alerts');
Route::post('/account/notifications/read', [NotificationController::class, 'read'])->name('account.notifications.read-all');
Route::post('/account/notifications/{key}/discussion', [NotificationController::class, 'openDiscussion'])
    ->where('key', '[a-f0-9]{64}')->middleware('throttle:60,1,mm-open-discussion')->name('account.notifications.discussion');
Route::post('/account/notifications/{key}/review', [NotificationController::class, 'openProductReview'])
    ->where('key', '[a-f0-9]{64}')->middleware('throttle:60,1,mm-open-review')->name('account.notifications.review');
Route::post('/account/notifications/{key}/message', [NotificationController::class, 'openMessage'])
    ->where('key', '[a-f0-9]{64}')->middleware('throttle:60,1,mm-open-message')->name('account.notifications.message');
Route::post('/account/notifications/{key}/circle', [NotificationController::class, 'openCircle'])
    ->where('key', '[a-f0-9]{64}')->middleware('throttle:60,1,mm-open-circle')->name('account.notifications.circle');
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

Route::post('/shop/store/{selection}/bag', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'addToBag'])->whereNumber('selection')->middleware('throttle:90,1')->name('channel.bag.add');
Route::post('/cart/store/remove', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'removeFromBag'])->name('channel.bag.remove');
Route::post('/cart/store/move-to-receipts', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'moveToReceipts'])->name('channel.bag.move');
Route::post('/cart/store/checkout', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'checkoutBag'])->middleware('throttle:20,1')->name('channel.bag.checkout');
Route::post('/shop/store/{selection}/checkout', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'checkout'])->whereNumber('selection')->middleware('throttle:20,1')->name('channel.checkout');
Route::get('/account/shop-orders/{uuid}', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'receipt'])->whereUuid('uuid')->name('channel.receipt');
Route::post('/account/shop-orders/{uuid}/resume', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'resume'])->whereUuid('uuid')->middleware('throttle:20,1')->name('channel.resume');

Route::get('/account/shop-orders', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'receipts'])->name('channel.receipts');
Route::get('/maker/{id}/channel-orders', [\App\Http\Controllers\Marketplace\ChannelCheckoutController::class, 'maker'])->whereNumber('id')->name('channel.statement');

Route::get('/watch/{videoId}/products/{tagId}', [\App\Http\Controllers\Marketplace\TaggedProductController::class, 'show'])->whereNumber(['videoId', 'tagId'])->name('watch.preview');
Route::post('/watch/{videoId}/products/{tagId}/save', [\App\Http\Controllers\Marketplace\TaggedProductController::class, 'save'])->middleware('throttle:90,1')->whereNumber(['videoId', 'tagId'])->name('watch.preview-save');

Route::get('/maker/{id}/store-orders', [\App\Http\Controllers\Marketplace\ExternalOrderStoreController::class, 'index'])->whereNumber('id')->name('external-orders');
Route::post('/maker/{id}/store-orders', [\App\Http\Controllers\Marketplace\ExternalOrderStoreController::class, 'bind'])->whereNumber('id')->middleware('throttle:12,1')->name('external-orders.bind');
Route::post('/maker/{id}/store-orders/{uuid}/pause', [\App\Http\Controllers\Marketplace\ExternalOrderStoreController::class, 'pause'])->whereNumber('id')->whereUuid('uuid')->name('external-orders.pause');
