<?php

use App\Http\Controllers\DanceSiteController;
use App\Http\Middleware\DanceStudioAccess;
use Illuminate\Support\Facades\Route;

Route::domain(DanceStudioAccess::HOST)->name('dance.')->group(function (): void {
    Route::middleware(DanceStudioAccess::class.':public')->group(function (): void {
        Route::get('/', [DanceSiteController::class, 'home'])->name('home');
        Route::get('/programs/{slug}', [DanceSiteController::class, 'program'])->name('program');
    });
    Route::view('/family', 'dance.portal', ['portal' => 'family'])->middleware(DanceStudioAccess::class)->name('family');
    Route::view('/studio', 'dance.portal', ['portal' => 'studio'])->middleware(DanceStudioAccess::class.':staff')->name('studio');
});

require __DIR__.'/dance.php';
