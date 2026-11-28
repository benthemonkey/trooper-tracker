<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use TroopTracker\Plugins\OutsideTroops\Http\Controllers\RequestOutsideTroopCreditController;
use TroopTracker\Plugins\OutsideTroops\Http\Controllers\ShowOutsideTroopFormController;

// Served under /plugins/outside-troops, named plugins.outside-troops.*, for signed-in active troopers.

Route::get('/', ShowOutsideTroopFormController::class)->name('form');
Route::post('/', RequestOutsideTroopCreditController::class)->name('request');
