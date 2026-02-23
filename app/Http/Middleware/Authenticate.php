<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;

class Authenticate extends Middleware
{
    /**
     * Microservicio API-only: no redirigir, siempre retornar 401 JSON.
     */
    protected function redirectTo($request): ?string
    {
        return null;
    }
}
