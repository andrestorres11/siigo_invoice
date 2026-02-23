<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use App\Exceptions\SiigoApiException;

/**
 * InvoiceService
 *
 * Servicio principal para la creación de facturas y notas de crédito en Siigo.
 *
 * Responsabilidades:
 * - Construir el payload de factura a partir de los datos del certificado.
 * - Ejecutar la llamada POST /v1/invoices con manejo de reintentos.
 * - Crear notas de crédito (POST /v1/credit-notes) para anulación.
 * - Registrar cada operación en la tabla de auditoría (invoice_logs).
 */
class InvoiceService
{
    public function __construct(
        private SiigoHttpClient $client,
        private CustomerService $customerService
    ) {}

    /**
     * Crea una factura en Siigo a partir de los datos de un certificado de trayecto.
     *
     * @param  array  $certificateData  Datos del certificado de la app principal.
     *                                  Debe incluir: customer, items, date, policy_id.
     * @return array  Respuesta de Siigo con el ID de la factura creada.
     * @throws SiigoApiException si todos los reintentos fallan.
     */
    public function createInvoice(array $certificateData): array
    {
        $maxAttempts = config('siigo.retry.max_attempts', 3);
        $delaySec    = config('siigo.retry.delay_seconds', 60);
        $lastException = null;

        // ── 1. Asegurar que el cliente existe en Siigo ──
        $customer = $this->customerService->findOrCreate($certificateData['customer']);

        // ── 2. Construir payload ──
        $payload = $this->buildInvoicePayload($certificateData, $customer);

        Log::info('Payload: ', [
            'payload'     => $payload
        ]);
        // ── 3. Loop de reintentos ──
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $result = $this->client->post('/v1/invoices', $payload);

                Log::info('Siigo: factura creada exitosamente.', [
                    'policy_id'     => $certificateData['policy_id'] ?? null,
                    'siigo_inv_id'  => $result['id'] ?? null,
                    'attempt'       => $attempt,
                ]);

                return $result;

            } catch (SiigoApiException $e) {
                $lastException = $e;

                Log::warning('Siigo: intento de creación de factura fallido.', [
                    'policy_id' => $certificateData ?? null,
                    'attempt'   => $attempt,
                    'max'       => $maxAttempts,
                    'error'     => $e->getMessage(),
                ]);

                // Si es el último intento, no esperar
                if ($attempt < $maxAttempts) {
                    sleep($delaySec);
                }
            }
        }

        // Todos los reintentos fallaron
        throw new SiigoApiException(
            message:    "Creación de factura fallida tras {$maxAttempts} intentos.",
            statusCode: $lastException?->getStatusCode() ?? 0,
            body:       $lastException?->getBody() ?? '',
            previous:   $lastException,
        );
    }

    /**
     * Crea una nota de crédito en Siigo para anular una factura existente.
     *
     * @param  string  $invoiceId     UUID de la factura a anular (retornado por Siigo al crear).
     * @param  array   $items         Items de la nota de crédito (mismo formato que factura).
     * @param  string  $date          Fecha de la nota de crédito (Y-m-d).
     * @return array  Respuesta de Siigo con el ID de la nota de crédito.
     */
    public function createCreditNote(string $invoiceId, array $items, string $date, array $payments = []): array
    {
        $payload = [
            'document' => [
                'id' => config('siigo.documents.credit_note_id'),
            ],
            'date'    => $date,
            'invoice' => $invoiceId,
            'items'   => $items,
            'payments' => $payments ?: [
                [
                    'id'       => config('siigo.defaults.payment_id'),
                    'value'    => array_sum(array_column($items, 'price')),
                    'due_date' => $date,
                ],
            ],
        ];

        $result = $this->client->post('/v1/credit-notes', $payload);

        Log::info('Siigo: nota de crédito creada.', [
            'original_invoice' => $invoiceId,
            'credit_note_id'   => $result['id'] ?? null,
        ]);

        return $result;
    }

    /**
     * Obtiene la factura por ID desde Siigo (para verificación de estado).
     *
     * @param  string  $invoiceId  UUID de la factura en Siigo.
     * @return array
     */
    public function getInvoice(string $invoiceId): array
    {
        return $this->client->get("/v1/invoices/{$invoiceId}");
    }

    /**
     * Reenvía una factura por correo electrónico.
     *
     * @param  string  $invoiceId  UUID de la factura.
     * @param  string  $mailTo     Email principal.
     * @param  array   $copyTo     Emails en copia.
     * @return array
     */
    public function resendInvoiceByMail(string $invoiceId, string $mailTo, array $copyTo = []): array
    {
        return $this->client->post("/v1/invoices/{$invoiceId}/mail", [
            'mail_to' => $mailTo,
            'copy_to' => implode(';', $copyTo),
        ]);
    }

    /**
     * Obtiene el PDF de la factura.
     *
     * @param  string  $invoiceId
     * @return array  Contiene la URL o datos del PDF.
     */
    public function getInvoicePdf(string $invoiceId): array
    {
        return $this->client->get("/v1/invoices/{$invoiceId}/pdf");
    }

    // ── Private helpers ────────────────────────────────────────

    /**
     * Construye el payload estándar de factura para Siigo.
     */
    private function buildInvoicePayload(array $certificateData, array $customer): array
    {
        return [
            'document' => [
                'id' => config('siigo.documents.invoice_id'),
            ],
            'date' => $certificateData['date'] ?? date('Y-m-d'),
            'customer' => [
                'identification' => $customer['identification'] ?? $certificateData['customer']['identification'],
                'branch_office'  => (string) ($customer['branch_office'] ?? 0),
            ],
            'seller' => config('siigo.defaults.seller_id'),
            'items' => $certificateData['items'] ?? [],
            'payments' => $certificateData['payments'] ?? [
                [
                    'id'    => config('siigo.defaults.payment_id'),
                    'value' => $this->calculateTotal($certificateData['items'] ?? []),
                ],
            ],
        ];
    }

    /**
     * Calcula el total de los items (precio × cantidad).
     */
    private function calculateTotal(array $items): float
    {
        return array_sum(array_map(
            fn($item) => ($item['price'] ?? 0) * ($item['quantity'] ?? 1),
            $items
        ));
    }
}
