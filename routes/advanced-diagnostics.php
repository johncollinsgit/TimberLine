<?php

use App\Http\Controllers\Marketing\AdvancedDiagnosticsController;
use Illuminate\Support\Facades\Route;

// Included in the authenticated marketing group after tenant.access.
Route::middleware(['module:reporting', 'module:diagnostics_advanced'])->group(function (): void {
    Route::get('/diagnostics', [AdvancedDiagnosticsController::class, 'index'])->name('diagnostics.index');
    Route::get('/diagnostics/deliveries.csv', [AdvancedDiagnosticsController::class, 'export'])->name('diagnostics.export');
});
