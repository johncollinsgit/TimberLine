<?php

use App\Http\Controllers\Marketplace\CommunityController;
use Illuminate\Support\Facades\Route;

Route::prefix('/community')->name('community.')->group(function (): void {
    Route::get('/', [CommunityController::class, 'index'])->name('index');
    Route::get('/mine', [CommunityController::class, 'mine'])->name('mine');
    Route::get('/featured', [CommunityController::class, 'featured'])->name('featured');
    Route::get('/featured/{entry}/photo', [CommunityController::class, 'featuredPhoto'])->whereNumber('entry')->name('featured.photo');
    Route::post('/posts', [CommunityController::class, 'store'])->middleware('throttle:12,1,mm-community-entry')->name('store');
    Route::get('/posts/{entry}', [CommunityController::class, 'show'])->whereNumber('entry')->name('show');
    Route::post('/posts/{entry}/comments', [CommunityController::class, 'store'])->whereNumber('entry')->middleware('throttle:12,1,mm-community-entry')->name('reply');
    Route::get('/entries/{entry}', [CommunityController::class, 'permalink'])->whereNumber('entry')->name('permalink');
    Route::get('/entries/{entry}/photo', [CommunityController::class, 'photo'])->whereNumber('entry')->name('photo');
    Route::post('/entries/{entry}/like', [CommunityController::class, 'like'])->whereNumber('entry')->middleware('throttle:90,1')->name('like');
    Route::post('/entries/{entry}/report', [CommunityController::class, 'report'])->whereNumber('entry')->middleware('throttle:12,60')->name('report');
    Route::post('/entries/{entry}/withdraw', [CommunityController::class, 'withdraw'])->whereNumber('entry')->name('withdraw');
    Route::post('/entries/{entry}/feature-permission', [CommunityController::class, 'consent'])->whereNumber('entry')->name('consent');
});
