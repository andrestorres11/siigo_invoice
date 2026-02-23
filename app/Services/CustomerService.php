<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use App\Exceptions\SiigoApiException;

/**
 * CustomerService
 *
 * Gestiona la validación y creación de clientes en Siigo.
 *
 * Flujo "lookup-or-create":
 *   1. Buscar cliente por identificación + branch_office.
 *   2. Si existe → devolver sus datos (ID interno de Siigo).
 *   3. Si no existe → crear el cliente con los datos proporcionados.
 *
 * Este servicio se consume antes de crear una factura, asegurando que
 * el cliente siempre exista en Siigo.
 */
class CustomerService
{
    public function __construct(
        private SiigoHttpClient $client
    ) {}

    /**
     * Busca un cliente por identificación.
     *
     * @param  string  $identification  NIT o cédula del cliente.
     * @param  int     $branchOffice    Sucursal (default 0).
     * @return array|null               Datos del cliente si existe, null si no.
     */
    public function findByIdentification(string $identification, int $branchOffice = 0): ?array
    {
        $results = $this->client->get('/v1/customers', [
            'identification' => $identification,
            'branch_office'  => (string) $branchOffice,
        ]);

        // La API retorna un array de clientes; tomamos el primero si existe
        if (is_array($results) && !empty($results)) {
            $first = $results[0] ?? $results;
            Log::debug('Siigo: cliente encontrado.', [
                'identification' => $identification,
                'siigo_id'       => $first['id'] ?? null,
            ]);
            return $first;
        }

        return null;
    }

    /**
     * Crea un nuevo cliente en Siigo.
     *
     * @param  array  $customerData  Estructura según API de Siigo:
     *                               person_type, id_type, identification, name, address, phones, contacts.
     * @return array  Datos del cliente creado (incluye ID de Siigo).
     * @throws SiigoApiException
     */
    public function create(array $customerData): array
    {
        $created = $this->client->post('/v1/customers', $customerData);

        Log::info('Siigo: cliente creado exitosamente.', [
            'identification' => $customerData['identification'] ?? null,
            'siigo_id'       => $created['id'] ?? null,
        ]);

        return $created;
    }

    /**
     * Busca o crea un cliente. Punto de entrada principal para el flujo de facturación.
     *
     * @param  array  $customerData  Debe contener al menos: identification, person_type, id_type, name, address.
     * @return array  Datos del cliente (existente o recién creado).
     */
    public function findOrCreate(array $customerData): array
    {
        $identification = $customerData['identification'];
        $branchOffice   = (int) ($customerData['branch_office'] ?? 0);

        $existing = $this->findByIdentification($identification, $branchOffice);

        if ($existing !== null) {
            return $existing;
        }

        return $this->create($customerData);
    }
}
