<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Configurar para subdirectorio /backend/
$_SERVER['SCRIPT_NAME'] = '/ap/siigo-invoice-microservice/index.php';

if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/../vendor/autoload.php';

$app = require_once __DIR__.'/../bootstrap/app.php';

$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

$response = $kernel->handle(
    $request = Request::capture()
);

$response->send();

$kernel->terminate($request, $response);