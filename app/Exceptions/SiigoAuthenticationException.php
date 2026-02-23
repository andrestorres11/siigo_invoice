<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * SiigoAuthenticationException
 *
 * Se lanza cuando no se puede obtener ni refrescar el token de Siigo.
 */
class SiigoAuthenticationException extends RuntimeException
{
    public function __construct(string $message = 'Error de autenticación con Siigo.', int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }
}
