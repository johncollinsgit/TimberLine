<?php

use App\Http\Controllers\Community\CommunityController;
use Illuminate\Support\Facades\Route;

Route::get('/community', fn () => redirect()->route('community.home', ['tenant' => config('soccer.tenant_slug')]))->name('community.entry');
Route::get('/community/sw.js', fn () => response()->file(public_path('community-assets/sw.js'), [
    'Content-Type' => 'application/javascript', 'Cache-Control' => 'no-cache', 'Service-Worker-Allowed' => '/community/',
]))->name('community.worker');
Route::middleware(['auth', 'verified', 'tenant.access'])->prefix('community')->name('community.')->group(function () {
    Route::get('/home', [CommunityController::class, 'index'])->name('home');
    Route::post('/push/status', [CommunityController::class, 'status'])->name('push.status');
    Route::post('/push/subscription', [CommunityController::class, 'subscribe'])->name('push.subscribe');
    Route::delete('/push/subscription', [CommunityController::class, 'unsubscribe'])->name('push.unsubscribe');
});
