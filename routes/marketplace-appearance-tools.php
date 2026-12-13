<?php

use App\Http\Controllers\Marketplace\AppearanceCalendarController;
use Illuminate\Support\Facades\Route;

Route::get('/makers/{makerId}/markets/{marketId}.ics', AppearanceCalendarController::class)
    ->whereNumber(['makerId', 'marketId'])->name('maker-appearance.calendar');
