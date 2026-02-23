<?php

use Illuminate\Support\Facades\Route;

// Health check - sin autenticación, sin prefijo /api
Route::get('/health', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'siigo-invoice-microservice',
        'timestamp' => now()->toIso8601String()
    ]);
});