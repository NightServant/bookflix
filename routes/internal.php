<?php

use App\Http\Controllers\Internal\HarvestController;
use Illuminate\Support\Facades\Route;

/*
 * The internal harvest API (Task 8.7), mounted in bootstrap/app.php under /internal/harvest with the `api` group (no session, no cookies, no
 * CSRF), a throttle and the service token (`harvest.token`). Only the admin screen calls it, through App\Harvest\HarvestApi.
 */

Route::get('ready', [HarvestController::class, 'ready'])->name('ready');
Route::post('promote', [HarvestController::class, 'promote'])->name('promote');
Route::post('decide', [HarvestController::class, 'decide'])->name('decide');
