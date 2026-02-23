<?php

return [
    'default'  => env('LOG_CHANNEL', 'stack'),
    'channels' => [
        'stack'  => [
            'driver'   => 'stack',
            'channels' => ['daily'],
            'ignore_exceptions' => false,
        ],
        'daily'  => [
            'driver' => 'daily',
            'path'   => storage_path('logs/laravel.log'),
            'level'  => env('LOG_LEVEL', 'info'),
            'days'   => 14,
        ],
        'stderr' => [
            'driver'    => 'monolog',
            'handler'   => Monolog\Handler\StreamHandler::class,
            'formatter' => Monolog\Formatter\LineFormatter::class,
            'with'      => ['stream' => 'php://stderr'],
        ],
    ],
];
