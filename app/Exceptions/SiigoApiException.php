<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * SiigoApiException
 *
 * Se lanza cuando una llamada a la API de Siigo falla (distinto de auth).
 *携eva el status code HTTP y el body de la respuesta para diagnóstico.
 */
class SiigoApiException extends RuntimeException
{
    public function __construct(
        string          $message    = 'Error en la API de Siigo.',
        private int     $statusCode = 0,
        private string  $body       = '',
        ?\Throwable     $previous   = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    /**
     * @return int  HTTP status code de la respuesta de Siigo.
     */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return string  Body de la respuesta de Siigo (para logging/auditoría).
     */
    public function getBody(): string
    {
        return $this->body;
    }
}
