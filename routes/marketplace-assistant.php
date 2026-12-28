<?php

use App\Http\Controllers\Marketplace\ApplicationAssistantController;
use Illuminate\Support\Facades\Route;

Route::prefix('maker/{id}/my-applications')->where(['id' => '[0-9]+'])->controller(ApplicationAssistantController::class)
    ->middleware('throttle:90,1,mm-application-drafts')->name('assistant.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:12,1,mm-application-import')->name('store');
        Route::get('/{draft}', 'show')->whereUuid('draft')->name('show');
        Route::post('/{draft}', 'update')->whereUuid('draft')->name('update');
        Route::post('/{draft}/share', 'share')->whereUuid('draft')->name('share');
        Route::get('/{draft}/files/{file}', 'download')->whereUuid('draft')
            ->whereIn('file', ['original', 'previous', 'receipt', 'document', 'copy'])->middleware('throttle:20,1,mm-application-files')->name('file');
    });
