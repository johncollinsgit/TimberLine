<?php

use App\Http\Controllers\Marketplace\ApplicationsController;
use Illuminate\Support\Facades\Route;

Route::name('applications.')->controller(ApplicationsController::class)->group(function () {
    Route::get('/maker/{id}/markets/application-details', 'details')->whereNumber('id')->name('details');
    Route::post('/maker/{id}/markets/application-details', 'saveDetails')->whereNumber('id')->middleware('throttle:30,1')->name('details.save');
    Route::get('/markets/{marketId}/apply', 'apply')->whereNumber('marketId')->name('apply');
    Route::post('/markets/{marketId}/apply/sign-in', 'signIn')->whereNumber('marketId')->middleware('throttle:30,1')->name('sign-in');
    Route::post('/markets/{marketId}/apply/{makerId}', 'submit')->whereNumber(['marketId', 'makerId'])->middleware('throttle:30,1')->name('submit');
    Route::post('/markets/{marketId}/apply/{makerId}/alerts', 'alerts')->whereNumber(['marketId', 'makerId'])->middleware('throttle:30,1')->name('alerts');
    Route::prefix('/organizer/markets/{marketId}/applications')->whereNumber('marketId')->group(function () {
        Route::get('/', 'manage')->name('manage');
        Route::post('/settings', 'configure')->middleware('throttle:30,1')->name('configure');
        Route::post('/{makerId}/review', 'review')->whereNumber('makerId')->middleware('throttle:90,1')->name('review');
        Route::post('/booths', 'assign')->middleware('throttle:90,1')->name('assign');
    });
});
