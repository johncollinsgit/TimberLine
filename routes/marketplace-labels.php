<?php

use App\Http\Controllers\Marketplace\MarketplaceLabelController;
use Illuminate\Support\Facades\Route;

Route::prefix('/maker/{id}/orders/{order}/labels')->whereNumber(['id', 'order'])->controller(MarketplaceLabelController::class)->group(function (): void {
    Route::get('/', 'show')->name('maker.labels');
    Route::post('/', 'update')->middleware('throttle:30,1,mm-fedex')->name('maker.labels.update');
    Route::get('/{index}/slip', 'slip')->whereNumber('index')->name('maker.labels.slip');
    Route::get('/{index}/print', 'print')->whereNumber('index')->middleware('throttle:30,1,mm-fedex-print')->name('maker.labels.print');
});
