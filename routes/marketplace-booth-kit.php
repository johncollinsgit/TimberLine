<?php

use App\Http\Controllers\Marketplace\MakerBoothKitController;
use Illuminate\Support\Facades\Route;

Route::get('/maker/{id}/upcoming-markets/{market}/booth-kit', MakerBoothKitController::class)
    ->middleware('throttle:50,1,mm-event-alerts')->whereNumber(['id', 'market'])->name('plus.booth-kit');
