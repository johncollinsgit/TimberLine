<?php

use App\Http\Controllers\WebsiteCatalogController;
use Illuminate\Support\Facades\Route;

Route::post('/products/{product}/duplicate', [WebsiteCatalogController::class, 'duplicate'])->whereNumber('product')->name('products.duplicate');
Route::post('/products/bulk', [WebsiteCatalogController::class, 'bulk'])->name('products.bulk');
Route::post('/products/import/preview', [WebsiteCatalogController::class, 'previewImport'])->name('products.import.preview');
