<?php

use App\Http\Controllers\Trajectory\AccountLedgerController;
use App\Http\Controllers\Trajectory\CashForecastController;
use App\Http\Controllers\Trajectory\MedicalDocumentController;
use App\Http\Controllers\Trajectory\PlanningController as Planning;
use App\Http\Controllers\Trajectory\ProfitLossExportController;
use App\Http\Controllers\Trajectory\ProfitLossRefreshController;
use App\Http\Controllers\Trajectory\TrajectoryController as Trajectory;
use Illuminate\Support\Facades\Route;

Route::get('/trajectory/welcome', fn () => view('trajectory.welcome'))->name('trajectory.welcome');

require __DIR__.'/trajectory-signup.php';

Route::middleware(['auth', 'verified', 'throttle:120,1'])->prefix('trajectory')->group(function (): void {
    Route::get('/', [Trajectory::class, 'index'])->name('trajectory.index');
    Route::get('/session-token', [Trajectory::class, 'sessionToken']);
    Route::get('/businesses', [Planning::class, 'businesses']);
    Route::post('/businesses', [Planning::class, 'addBusiness']);
    Route::post('/invites/accept', [Trajectory::class, 'acceptInvite'])->name('trajectory.acceptInvite');
    Route::prefix('/spaces/{space}')->whereNumber('space')->group(function (): void {
        Route::patch('/household-runway', [\App\Http\Controllers\Trajectory\HouseholdRunwayController::class, 'update']);
        Route::post('/household-runway/sales-history', [\App\Http\Controllers\Trajectory\HouseholdRunwayController::class, 'refreshSales'])->middleware('throttle:6,1,trajectory-runway-sales');
        Route::get('/annual-plan/accounts', [\App\Http\Controllers\Trajectory\AnnualCashPlanController::class, 'page'])->name('trajectory.annual-plan.accounts');
        Route::post('/annual-plan/accounts', [\App\Http\Controllers\Trajectory\AnnualCashPlanController::class, 'save']);
        Route::get('/annual-plan', [\App\Http\Controllers\Trajectory\CategoryPlanController::class, 'page'])->name('trajectory.annual-plan');
        Route::post('/annual-plan/categories', [\App\Http\Controllers\Trajectory\CategoryPlanController::class, 'save'])->name('trajectory.annual-plan.categories');
        Route::post('/annual-plan', [\App\Http\Controllers\Trajectory\AnnualCashPlanController::class, 'save']);
        Route::get('/cash-forecast', [CashForecastController::class, 'page'])->name('trajectory.cash-forecast');
        Route::post('/cash-forecast-profit-loss', [ProfitLossRefreshController::class, 'forecast'])->middleware('throttle:5,1,pnl-refresh');
        Route::get('/cash-forecasts', [CashForecastController::class, 'index']);
        Route::post('/cash-forecasts', [CashForecastController::class, 'save']);
        Route::get('/cash-forecasts/{scenario}', [CashForecastController::class, 'show'])->whereNumber('scenario');
        Route::patch('/cash-forecasts/{scenario}', [CashForecastController::class, 'save'])->whereNumber('scenario');
        Route::post('/cash-forecasts/{scenario}/apply', [CashForecastController::class, 'apply'])->whereNumber('scenario');
        Route::patch('/workspace', [Planning::class, 'settings']);
        Route::post('/accounts/{account}/assign', [Planning::class, 'assign']);
        Route::post('/transactions/{transaction}/anomaly', [Planning::class, 'anomaly']);
        Route::get('/banks/{connection}/accounts', [Planning::class, 'bankAccounts'])->middleware('throttle:10,1,trajectory-bank-mapping');
        Route::post('/banks/{connection}/accounts', [Planning::class, 'mapBankAccounts'])->middleware('throttle:10,1,trajectory-bank-mapping');
        Route::post('/bud', [Planning::class, 'bud'])->middleware('throttle:15,1');
        Route::post('/debt-scenarios', [Planning::class, 'debtScenarios'])->middleware('throttle:20,1');
        Route::get('/transactions/{transaction}/match', [Trajectory::class, 'transferMatch'])->whereNumber('transaction');
        Route::post('/transactions/{transaction}/match/undo', [Trajectory::class, 'undoTransferMatch'])->whereNumber('transaction');
        Route::get('/reconciliation', [Trajectory::class, 'reconciliation'])->name('trajectory.reconciliation');
        Route::post('/reconciliation', [Trajectory::class, 'reconcile'])->name('trajectory.reconcile');
        Route::get('/combined', [Trajectory::class, 'combined'])->name('trajectory.combined');
        Route::post('/sms/verify', [Trajectory::class, 'verifySms'])->name('trajectory.verifySms')->middleware('throttle:3,10');
        Route::post('/sms/confirm', [Trajectory::class, 'confirmSms'])->name('trajectory.confirmSms')->middleware('throttle:5,10');
        Route::patch('/review-email', [Trajectory::class, 'reviewEmailPreferences'])->name('trajectory.reviewEmailPreferences');
        foreach (['medical/needs/{need}/documents', 'medical/documents'] as $documentPath) {
            Route::prefix($documentPath)->whereNumber('need')->group(function (): void {
                Route::get('/', [MedicalDocumentController::class, 'index']);
                Route::post('/', [MedicalDocumentController::class, 'store'])->middleware('throttle:20,1');
                Route::get('/{document}', [MedicalDocumentController::class, 'download'])->whereNumber('document');
            });
        }
        Route::get('/plan-context', [Trajectory::class, 'planContext'])->name('trajectory.plan-context');
        Route::get('/house', \App\Http\Controllers\Trajectory\HouseController::class)->name('trajectory.house');
        Route::get('/dashboard', [Trajectory::class, 'dashboard'])->name('trajectory.dashboard');
        Route::get('/profit-loss/accounts/transactions', [AccountLedgerController::class, 'show'])->middleware('throttle:15,1,pnl-account-ledger')->name('trajectory.profit-loss.account-transactions');
        Route::get('/profit-loss/export/{format}', [ProfitLossExportController::class, 'show'])->whereIn('format', ['csv', 'pdf', 'print'])->name('trajectory.profit-loss.export');
        Route::post('/profit-loss/refresh', [ProfitLossRefreshController::class, 'store'])->middleware('throttle:5,1,pnl-refresh')->name('trajectory.profit-loss.refresh');
        Route::post('/evidence', [Trajectory::class, 'evidence'])->name('trajectory.evidence');
        Route::post('/accounts', [Trajectory::class, 'account'])->name('trajectory.account');
        Route::patch('/accounts/{account}/name', [Trajectory::class, 'renameAccount'])->whereNumber('account')->name('trajectory.renameAccount');
        Route::patch('/accounts/{account}', [Trajectory::class, 'updateAccount'])->name('trajectory.updateAccount');
        Route::patch('/transactions/{transaction}', [Trajectory::class, 'classify'])->name('trajectory.classify');
        Route::get('/card-check', [\App\Http\Controllers\Trajectory\LedgerChangeController::class, 'cards'])->middleware('throttle:8,1');
        Route::get('/transactions/{transaction}/pattern', [\App\Http\Controllers\Trajectory\LedgerChangeController::class, 'pattern'])->whereNumber('transaction');
        Route::post('/ledger-changes', [\App\Http\Controllers\Trajectory\LedgerChangeController::class, 'store']);
        Route::post('/ledger-changes/{receipt}/undo', [\App\Http\Controllers\Trajectory\LedgerChangeController::class, 'undo'])->whereNumber('receipt');
        Route::post('/transactions/bulk-classify', [Trajectory::class, 'bulkClassify'])->name('trajectory.bulkClassify');
        Route::post('/transactions/{transaction}/undo', [Trajectory::class, 'undo'])->name('trajectory.undo');
        Route::post('/transactions/{transaction}/split', [Trajectory::class, 'split'])->name('trajectory.split');
        Route::post('/records', [Trajectory::class, 'saveRecord'])->name('trajectory.saveRecord');
        Route::patch('/records/{record}', [Trajectory::class, 'saveRecord'])->name('trajectory.updateRecord');
        Route::delete('/records/{record}', [Trajectory::class, 'archiveRecord'])->name('trajectory.archiveRecord');
        Route::post('/records/{record}/sell', [Trajectory::class, 'sellMetal'])->name('trajectory.sellMetal');
        Route::post('/imports/preview', [Trajectory::class, 'previewImport'])->name('trajectory.previewImport');
        Route::post('/imports/confirm', [Trajectory::class, 'confirmImport'])->name('trajectory.confirmImport');
        Route::post('/banks/link', [Trajectory::class, 'linkBank'])->name('trajectory.linkBank')->middleware('throttle:10,1,trajectory-bank-plaid-link');
        Route::post('/banks/exchange', [Trajectory::class, 'exchangeBank'])->name('trajectory.exchangeBank')->middleware('throttle:10,1,trajectory-bank-plaid-link');
        Route::post('/banks/simplefin', [\App\Http\Controllers\Trajectory\SimpleFinController::class, 'store'])->name('trajectory.simplefin')->middleware('throttle:5,1,trajectory-bank-simplefin-claim');
        Route::post('/banks/{connection}/sync', [Trajectory::class, 'syncBank'])->name('trajectory.syncBank')->middleware('throttle:5,1,trajectory-bank-sync');
        Route::delete('/banks/{connection}', [Trajectory::class, 'disconnectBank'])->name('trajectory.disconnectBank');
        Route::post('/invites', [Trajectory::class, 'invite'])->name('trajectory.invite');
        Route::delete('/members/{user}', [Trajectory::class, 'revokeMember'])->name('trajectory.revokeMember');
        Route::post('/links', [Trajectory::class, 'linkSpaces'])->name('trajectory.linkSpaces');
        Route::patch('/settings', [Trajectory::class, 'settings'])->name('trajectory.settings');
    });
});

require __DIR__.'/trajectory-analysis.php';
require __DIR__.'/trajectory-attribution.php';
require __DIR__.'/trajectory-assistant.php';
require __DIR__.'/trajectory-mobile.php';

require __DIR__.'/trajectory-classification.php';
require __DIR__.'/trajectory-budget-details.php';
