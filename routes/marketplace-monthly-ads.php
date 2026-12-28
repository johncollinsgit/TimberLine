<?php

use App\Http\Controllers\Marketplace\MonthlyAdController;
use Illuminate\Support\Facades\Route;

Route::prefix('/maker/{id}/advertising/monthly')->whereNumber('id')
    ->name('maker.monthly-ads')->controller(MonthlyAdController::class)->group(function (): void {
        Route::get('/', 'index');
        Route::post('/preview', 'preview')->middleware('throttle:12,1,mm-monthly-ad-preview')->name('.preview');
        Route::post('/goal', 'nextGoal')->middleware('throttle:12,1,mm-monthly-ad-goal')->name('.goal');
        Route::post('/checkout', 'checkout')->middleware('throttle:8,1,mm-monthly-ad-checkout')->name('.checkout');
        Route::post('/stop', 'stop')->middleware('throttle:8,1,mm-monthly-ad-stop')->name('.stop');
        Route::post('/report-email', 'reportEmail')->middleware('throttle:8,1,mm-monthly-ad-email')->name('.report-email');
        Route::get('/reports/{report}', 'report')->whereUuid('report')->name('.report');
    });
