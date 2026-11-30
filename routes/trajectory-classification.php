<?php

use App\Http\Controllers\Trajectory\ClassificationSuggestionController;
use App\Http\Controllers\Trajectory\HomeReviewController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'throttle:60,1'])->prefix('trajectory/spaces/{space}')->whereNumber('space')->group(function (): void {
    Route::post('/transactions/{transaction}/home-review', [HomeReviewController::class, 'confirm'])->whereNumber('transaction');
    Route::post('/classification-suggestions', [ClassificationSuggestionController::class, 'preview']);
});
