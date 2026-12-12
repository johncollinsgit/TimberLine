<?php

use App\Http\Controllers\Marketplace\MarketCloseoutController;
use Illuminate\Support\Facades\Route;

Route::controller(MarketCloseoutController::class)->group(function (): void {
    foreach (['organizer' => 'organizer/markets/{marketId}/closeout', 'maker' => 'maker/{makerId}/closeout'] as $role => $uri) {
        $id = $role === 'maker' ? 'makerId' : 'marketId';
        Route::get($uri, 'show')->whereNumber($id)->name($role.'.closeout');
        Route::post($uri, 'save')->whereNumber($id)->middleware('throttle:40,1,mm-closeout')->name($role.'.closeout.save');
        Route::get($uri.'/report.csv', 'export')->whereNumber($id)->name($role.'.closeout.export');
    }
});
