<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * Excepciones que no se reportan al log.
     */
    protected $dontReport = [];

    /**
     * Inputs que nunca se flashean en sesión.
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    /**
     * Todas las respuestas del microservicio son JSON.
     */
    public function render($request, Throwable $e): JsonResponse
    {
        if (config('app.debug')) {
            return response()->json([
                'error'   => true,
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
                'trace'   => collect($e->getTrace())->take(10)->toArray(),
            ], 500);
        }

        return response()->json([
            'error'   => true,
            'message' => 'Error interno del servidor.',
        ], 500);
    }
}
