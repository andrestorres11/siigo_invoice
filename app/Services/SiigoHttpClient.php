<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\Log;
use App\Exceptions\SiigoApiException;

/**
 * SiigoHttpClient
 *
 * Cliente HTTP centralizado para todas las llamadas a la API de Siigo.
 *
 * Responsabilidades:
 * - Inyectar automáticamente el Bearer token y el header Partner-Id.
 * - Manejar automáticamente el 401 (refresh token y reintentar una vez).
 * - Arrojar excepciones tipadas con información detallada del error.
 * - Registrar todas las llamadas exitosas y fallidas en logs.
 */
class SiigoHttpClient
{
    private Client $http;
    private SiigoAuthService $auth;

    public function __construct(SiigoAuthService $auth)
    {
        $this->auth = $auth;
        $this->http = new Client([
            'base_uri' => config('siigo.base_url'),
            'timeout'  => 30,
        ]);
    }

    /**
     * Realiza una petición HTTP autenticada a Siigo.
     *
     * @param  string  $method   GET, POST, PUT, DELETE
     * @param  string  $path     Ej: /v1/invoices
     * @param  array   $options  Opciones de Guzzle (json, query, headers adicionales…)
     * @param  bool    $retried  Flag interno para evitar retry infinito en 401.
     * @return array             Body de la respuesta decodificado.
     * @throws SiigoApiException
     */
    public function request(string $method, string $path, array $options = [], bool $retried = false): array
    {
        $token = $this->auth->getToken();

        // Construir headers base
        $headers = [
            'Authorization' => "Bearer {$token}",
            'Partner-Id'    => config('siigo.partner_id'),
            'Content-Type'  => 'application/json',
        ];

        // Merge con headers custom si los proporcionan
        if (isset($options['headers'])) {
            $headers = array_merge($headers, $options['headers']);
        }
        $options['headers'] = $headers;

        try {
            $response = $this->http->request($method, $path, $options);

            $statusCode = $response->getStatusCode();
            $body       = $response->getBody()->getContents();
            $decoded    = json_decode($body, true) ?? [];

            Log::debug('Siigo API: llamada exitosa.', [
                'method' => $method,
                'path'   => $path,
                'status' => $statusCode,
            ]);

            return $decoded;

        } catch (RequestException $e) {
            $statusCode = $e->getResponse()?->getStatusCode();

            // Auto-refresh en 401 (una sola vez)
            if ($statusCode === 401 && !$retried) {
                Log::warning('Siigo API: 401 recibido, refrescando token…', [
                    'path' => $path,
                ]);
                $this->auth->refreshToken();
                return $this->request($method, $path, $options, retried: true);
            }

            $responseBody = $e->getResponse()?->getBody()?->getContents() ?? '';

            Log::error('Siigo API: error en llamada.', [
                'method'        => $method,
                'path'          => $path,
                'status'        => $statusCode,
                'response_body' => $responseBody,
                'exception'     => $e->getMessage(),
            ]);

            throw new SiigoApiException(
                message:    "Error Siigo [{$statusCode}] en {$method} {$path}",
                statusCode: $statusCode ?? 0,
                body:       $responseBody,
                previous:   $e,
            );
        }
    }

    // ── Métodos de conveniencia ─────────────────────────────

    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, ['query' => $query]);
    }

    public function post(string $path, array $payload = []): array
    {
        return $this->request('POST', $path, ['json' => $payload]);
    }

    public function put(string $path, array $payload = []): array
    {
        return $this->request('PUT', $path, ['json' => $payload]);
    }

    public function delete(string $path): array
    {
        return $this->request('DELETE', $path);
    }
}
