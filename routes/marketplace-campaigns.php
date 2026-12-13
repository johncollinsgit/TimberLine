<?php

use App\Http\Controllers\Marketplace\LocalCampaignController;
use Illuminate\Support\Facades\Route;

Route::get('/local-campaigns', [LocalCampaignController::class, 'index'])->name('campaigns');
Route::post('/local-campaigns', [LocalCampaignController::class, 'store'])->name('campaigns.store');
Route::post('/local-campaigns/{campaign}/state', [LocalCampaignController::class, 'state'])->whereNumber('campaign')->name('campaigns.state');
