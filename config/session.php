<?php

return [
    'driver'    => env('SESSION_DRIVER', 'file'),
    'lifetime'  => env('SESSION_LIFETIME', 120),
    'files'     => storage_path('framework/sessions'),
    'connection' => env('SESSION_CONNECTION'),
    'table'     => 'sessions',
    'store'     => env('SESSION_STORE'),
    'lottery'   => [2, 100],
    'cookie'    => env('SESSION_COOKIE', 'siigo_session'),
    'path'      => '/',
    'domain'    => env('SESSION_DOMAIN'),
    'secure'    => env('SESSION_SECURE_COOKIE', false),
    'http_only' => true,
    'same_site' => 'lax',
];
