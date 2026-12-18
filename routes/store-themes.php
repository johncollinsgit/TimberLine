<?php

use App\Http\Controllers\StoreThemeController;
use Illuminate\Support\Facades\Route;

// Inside the managed website group, with the same module and membership gates.
Route::post('/redirects', [StoreThemeController::class, 'redirects'])->name('redirects.save');
Route::get('/themes/download', [StoreThemeController::class, 'download'])->name('themes.download');
Route::post('/themes/import', [StoreThemeController::class, 'import'])->name('themes.import');
Route::post('/themes/duplicate', [StoreThemeController::class, 'duplicate'])->name('themes.duplicate');
Route::post('/themes/{theme}/rename', [StoreThemeController::class, 'rename'])->whereNumber('theme')->name('themes.rename');
Route::post('/themes/{theme}/restore', [StoreThemeController::class, 'restore'])->whereNumber('theme')->name('themes.restore');
Route::delete('/themes/{theme}', [StoreThemeController::class, 'remove'])->whereNumber('theme')->name('themes.remove');
Route::put('/pages/{page}/address', [StoreThemeController::class, 'address'])->name('pages.address');
Route::post('/pages/{page}/restore', [StoreThemeController::class, 'restorePage'])->name('pages.restore');
