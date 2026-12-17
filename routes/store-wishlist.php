<?php

use App\Http\Controllers\WebsiteWishlistController;
use Illuminate\Support\Facades\Route;

Route::post('/account/wishlist/{product}', [WebsiteWishlistController::class, 'save'])
    ->whereNumber('product')->middleware('throttle:45,1,store-wishlist:')->name('managed-website.store.wishlist.save');
Route::delete('/account/wishlist/{product}', [WebsiteWishlistController::class, 'remove'])
    ->whereNumber('product')->middleware('throttle:45,1,store-wishlist:')->name('managed-website.store.wishlist.remove');
