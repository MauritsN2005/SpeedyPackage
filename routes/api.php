<?php

/*
 * Dit zijn de twee routes voor het facturatiesysteem. Sanctum controleert het token voordat een verzoek
 * doorgaat.
 */

use App\Http\Controllers\Api\V1\BillingExportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/facturatie')->middleware(['auth:sanctum', 'throttle:30,1'])->group(function (): void {
    Route::post('/exports', [BillingExportController::class, 'store'])->name('api.facturatie.exports');
    Route::post('/exports/{export}/bevestig', [BillingExportController::class, 'confirm'])
        ->whereNumber('export')->name('api.facturatie.bevestig');
});
