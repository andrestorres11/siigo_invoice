<?php

return [
    'default' => env('CACHE_DRIVER', 'array'),
    'stores'  => [
        'array'    => ['driver' => 'array', 'serialize' => false],
        'file'     => ['driver' => 'file', 'path' => storage_path('framework/cache/data')],
        'database' => ['driver' => 'database', 'table' => 'cache', 'connection' => null],
    ],
    'prefix'  => 'siigo_cache_',
];
