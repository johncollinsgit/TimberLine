<?php

use App\Http\Controllers\Marketplace\MakerFinanceController;
use Illuminate\Support\Facades\Route;

Route::prefix('/maker/{id}/payouts')->whereNumber('id')->name('maker.payouts.')
    ->middleware('throttle:20,10,mm-maker-payouts')->controller(MakerFinanceController::class)
    ->group(function (): void {
        Route::post('/', 'open')->name('open');
        Route::get('/statements/{uuid}', 'statement')->whereUuid('uuid')->name('statement');
        Route::get('/statements/{uuid}.csv', 'export')->whereUuid('uuid')->name('csv');
        Route::get('/{action}/{state}', 'resume')->whereIn('action', ['return', 'refresh'])
            ->where('state', '[a-zA-Z0-9]{48}')->name('resume');
    });
