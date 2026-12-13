<?php

use App\Http\Controllers\Marketplace\MarketplaceLabelController;
use Illuminate\Support\Facades\Route;

Route::get('/labels', [MarketplaceLabelController::class, 'operations'])->name('labels');
Route::post('/labels/{uuid}', [MarketplaceLabelController::class, 'review'])->whereUuid('uuid')->middleware('throttle:20,1,mm-label-review')->name('labels.review');
