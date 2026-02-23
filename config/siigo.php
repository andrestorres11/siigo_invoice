<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Siigo API Configuration
    |--------------------------------------------------------------------------
    | Centraliza todas las configuraciones para la integración con Siigo.
    | Credenciales, IDs de documentos, parámetros de retry y polling.
    |
    | Base de datos compatible: MySQL 8.0+, MariaDB 10.6+ (recomendado 10.11+)
    |--------------------------------------------------------------------------
    */

    'base_url' => env('SIIGO_API_BASE_URL', 'https://api.siigo.com'),

    'credentials' => [
        'username'   => env('SIIGO_USERNAME'),
        'access_key' => env('SIIGO_ACCESS_KEY'),
    ],

    'partner_id' => env('SIIGO_PARTNER_ID', 'SandboxSiigoApi'),

    'token' => [
        'ttl_minutes' => env('SIIGO_TOKEN_TTL_MINUTES', 55),
    ],

    'documents' => [
        'invoice_id'     => env('SIIGO_INVOICE_DOCUMENT_ID', 2372),
        'credit_note_id' => env('SIIGO_CREDIT_NOTE_DOCUMENT_ID', 2379),
    ],

    'defaults' => [
        'seller_id'  => env('SIIGO_DEFAULT_SELLER_ID', 901),
        'payment_id' => env('SIIGO_DEFAULT_PAYMENT_ID', 11009),
    ],

    'retry' => [
        'max_attempts'   => env('INVOICE_MAX_RETRIES', 3),
        'delay_seconds'  => env('INVOICE_RETRY_DELAY_SECONDS', 60),
    ],

    'processing' => [
        'batch_size'      => env('INVOICE_BATCH_SIZE', 50),
        'polling_interval' => env('INVOICE_POLLING_INTERVAL_SECONDS', 30),
    ],

    'security' => [
        'api_key'      => env('MICROSERVICE_API_KEY'),
        'allowed_ips'  => explode(',', env('MICROSERVICE_ALLOWED_IPS', '127.0.0.1,::1')),
    ],
];
