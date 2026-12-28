<?php

use App\Http\Controllers\Marketplace\FieldController;
use App\Http\Controllers\Marketplace\MakerSwitchController;
use App\Http\Controllers\Marketplace\ModernForestryAppController;
use Illuminate\Support\Facades\Route;

Route::view('/get-app', 'marketplace.get-app')->name('get-app');
Route::get('/maker/switch', MakerSwitchController::class)->name('maker.switch');
Route::get('/account/home', MakerSwitchController::class)->name('account.home');
Route::post('/account/home', [MakerSwitchController::class, 'save'])->middleware('throttle:30,1,mm-home')->name('account.home.save');
Route::get('/modern-forestry/app', ModernForestryAppController::class)->name('modern-forestry.app');

Route::controller(FieldController::class)->group(function () {
    Route::get('/invite', 'invite')->name('invite');
    Route::get('/invite/market', 'organizerCard')->name('invite.organizer');
    Route::get('/organizer/app', 'organizerApp')->name('organizer.app');
    Route::get('/organizer/app/manifest', 'organizerManifest')->name('organizer.manifest');
    Route::get('/invite/markets', 'markets')->name('invite.markets');
    Route::get('/invite/booth/{id}', 'booth')->whereNumber('id')->name('booth');
    Route::get('/mm-worker.js', 'worker')->name('worker');
    Route::post('/maker/{id}/promise', 'promise')->whereNumber('id')->middleware('throttle:10,1')->name('maker.promise');
});
