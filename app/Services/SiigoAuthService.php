<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Exceptions\SiigoAuthenticationException;

/**
 * SiigoAuthService
 *
 * Gestiona el ciclo de vida del token de autenticación con la API de Siigo.
 * - Solicita un nuevo token cuando no existe o está expirado.
 * - Persiste el token en la tabla siigo_token_cache (MariaDB) con TTL configurable.
 * - NO requiere Redis. Usa únicamente la base de datos existente.
 * - Provee un método de refresh forzoso en caso de 401.
 */
class SiigoAuthService
{
    private const TOKEN_KEY = 'siigo_access_token';

    private Client $http;

    public function __construct()
    {
        $this->http = new Client([
            'base_uri' => config('siigo.base_url'),
            'timeout'  => 15,
        ]);
    }

    /**
     * Obtiene el token válido actual (desde BD o solicitando uno nuevo).
     *
     * @return string  El access_token de Siigo.
     * @throws SiigoAuthenticationException si no se puede obtener el token.
     */
    public function getToken(): string
    {
        $cached = $this->getFromDb();

        if ($cached !== null) {
            return $cached;
        }

        return $this->requestNewToken();
    }

    /**
     * Fuerza la solicitud de un nuevo token, borra el registro actual en BD.
     * Útil cuando se recibe un 401 en una llamada posterior.
     *
     * @return string  El nuevo access_token.
     */
    public function refreshToken(): string
    {
        $this->forgetFromDb();
        return $this->requestNewToken();
    }

    // ─── Helpers de persistencia en BD ────────────────────────────────────

    /**
     * Lee el token desde la tabla siigo_token_cache.
     * Retorna null si no existe o ya expiró.
     */
    private function getFromDb(): ?string
    {
        $row = DB::table('siigo_token_cache')
            ->where('key', self::TOKEN_KEY)
            ->where('expires_at', '>', now())
            ->first();

        return $row?->value;
    }

    /**
     * Guarda o actualiza el token en la tabla siigo_token_cache.
     */
    private function putInDb(string $token, int $ttlMinutes): void
    {
        DB::table('siigo_token_cache')->updateOrInsert(
            ['key' => self::TOKEN_KEY],
            [
                'value'      => $token,
                'expires_at' => now()->addMinutes($ttlMinutes),
                'updated_at' => now(),
            ]
        );
    }

    /**
     * Elimina el token de la tabla siigo_token_cache.
     */
    private function forgetFromDb(): void
    {
        DB::table('siigo_token_cache')
            ->where('key', self::TOKEN_KEY)
            ->delete();
    }

    // ─── Llamada a Siigo ──────────────────────────────────────────────────

    /**
     * Llama al endpoint POST /auth de Siigo y persiste el token en BD.
     *
     * @return string
     * @throws SiigoAuthenticationException
     */
    private function requestNewToken(): string
    {
        try {
            $response = $this->http->post('/auth', [
                'json' => [
                    'username'   => config('siigo.credentials.username'),
                    'access_key' => config('siigo.credentials.access_key'),
                ],
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
            ]);

            $body = json_decode($response->getBody()->getContents(), true);

            if (!isset($body['access_token'])) {
                throw new SiigoAuthenticationException('Respuesta de auth no contiene access_token.');
            }

            // Persistir con TTL < expiración real para evitar usar un token caducado
            $ttlMinutes = config('siigo.token.ttl_minutes', 55);
            $this->putInDb($body['access_token'], $ttlMinutes);

            Log::info('Siigo: token obtenido y guardado en BD.', [
                'expires_in'     => $body['expires_in'] ?? 'unknown',
                'cached_ttl_min' => $ttlMinutes,
            ]);

            return $body['access_token'];

        } catch (RequestException $e) {
            Log::error('Siigo: error al solicitar token.', [
                'message' => $e->getMessage(),
                'code'    => $e->getResponse()?->getStatusCode(),
            ]);

            throw new SiigoAuthenticationException(
                'No se pudo autenticar con la API de Siigo: ' . $e->getMessage()
            );
        }
    }
}
