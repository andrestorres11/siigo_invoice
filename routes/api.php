<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MonitorController;

// Rutas protegidas con API Key
Route::middleware('apikey')->group(function () {
    
    // Gestión de facturas
    Route::prefix('api/invoices')->controller(InvoiceController::class)->group(function () {
        Route::post('queue', 'queue');
        Route::get('queue/{id}', 'getQueueStatus');
        Route::post('retry/{id}', 'retry');
        Route::get('siigo/{uuid}', 'getSiigoInvoice');
        Route::post('{uuid}/credit-note', 'createCreditNote');
        Route::post('{uuid}/resend', 'resendEmail');
    });
    
    // Monitor
    Route::prefix('api/monitor')->controller(MonitorController::class)->group(function () {
        Route::get('summary', 'summary');
        Route::get('activity', 'activity');
        Route::get('issues', 'issues');
        Route::get('metrics', 'metrics');
    });
});