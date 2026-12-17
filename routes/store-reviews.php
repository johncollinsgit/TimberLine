<?php

use App\Http\Controllers\WebsiteProductReviewController;
use Illuminate\Support\Facades\Route;

Route::post('/products/{handle}/reviews', [WebsiteProductReviewController::class, 'store'])
    ->middleware('throttle:6,1,store-reviews:')->name('managed-website.store.reviews.store');
