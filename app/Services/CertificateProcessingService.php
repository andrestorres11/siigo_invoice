<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Exceptions\SiigoApiException;

/**
 * CertificateProcessingService
 *
 * Servicio de procesamiento por lotes de certificados de trayecto.
 *
 * Flujo:
 *   1. Obtener certificados pendientes de la tabla local invoice_queue
 *      (la tabla se alimenta vía la API de ingreso desde la app principal).
 *   2. Para cada certificado: validar → crear factura en Siigo → registrar resultado.
 *   3. Actualizar estado: pending → processing → success | failed.
 *   4. Si falla y no ha agotado reintentos, volver a pending con incremento de retry_count.
 *
 * Este servicio es invocado por el artisan command `siigo:process-invoices`
 * que corre cada N segundos via Laravel Scheduler.
 */
class CertificateProcessingService
{
    public function __construct(
        private InvoiceService $invoiceService
    ) {}

    /**
     * Procesa un lote de certificados pendientes.
     *
     * @return array  Resumen: ['total', 'success', 'failed', 'skipped']
     */
    public function processBatch(): array
    {
        $batchSize = config('siigo.processing.batch_size', 50);
        $maxRetries = config('siigo.retry.max_attempts', 3);

        $summary = ['total' => 0, 'success' => 0, 'failed' => 0, 'skipped' => 0];

        // Obtener certificados pendientes (con lock para evitar procesamiento duplicado)
        $certificates = DB::table('invoice_queue')
            ->where('status', 'pending')
            ->where('retry_count', '<', $maxRetries)
            ->orderBy('created_at', 'asc')
            ->limit($batchSize)
            ->lockForUpdate()
            ->get();

        foreach ($certificates as $cert) {
            $summary['total']++;

            // Marcar como "en procesamiento"
            $this->updateStatus($cert->id, 'processing');

            try {
                $certificateData = $this->prepareCertificateData($cert);
                $result = $this->invoiceService->createInvoice($certificateData);

                // Éxito: guardar ID de factura de Siigo
                $this->updateStatus($cert->id, 'success', [
                    'siigo_invoice_id' => $result['id'] ?? null,
                    'siigo_response'   => json_encode($result),
                ]);

                $summary['success']++;

                Log::info('Certificado procesado exitosamente.', [
                    'queue_id'        => $cert->id,
                    'policy_id'       => $cert->policy_id,
                    'siigo_invoice'   => $result['id'] ?? null,
                ]);

            } catch (SiigoApiException $e) {
                $newRetryCount = ($cert->retry_count ?? 0) + 1;

                if ($newRetryCount >= $maxRetries) {
                    // Agotó reintentos → marcar como fallido definitivamente
                    $this->updateStatus($cert->id, 'failed', [
                        'error_message' => $e->getMessage(),
                        'retry_count'   => $newRetryCount,
                    ]);
                    $summary['failed']++;
                } else {
                    // Volver a pending para el próximo ciclo
                    $this->updateStatus($cert->id, 'pending', [
                        'retry_count'  => $newRetryCount,
                        'error_message' => $e->getMessage(),
                    ]);
                    $summary['skipped']++;
                }

                Log::error('Error procesando certificado.', [
                    'queue_id'    => $cert->id,
                    'policy_id'   => $cert->policy_id,
                    'retry'       => $newRetryCount,
                    'error'       => $e->getMessage(),
                ]);

            } catch (\Throwable $e) {
                // Error inesperado → failed inmediato
                $this->updateStatus($cert->id, 'failed', [
                    'error_message' => 'Error inesperado: ' . $e->getMessage(),
                ]);
                $summary['failed']++;

                Log::error('Error inesperado procesando certificado.', [
                    'queue_id'  => $cert->id,
                    'exception' => $e,
                ]);
            }
        }

        Log::info('Lote de procesamiento completado.', $summary);

        return $summary;
    }

    /**
     * Reintenta manualmente un certificado fallido (desde el monitor).
     *
     * @param  int  $queueId  ID en la tabla invoice_queue.
     * @return array          Resultado del reintento.
     */
    public function retryById(int $queueId): array
    {
        $cert = DB::table('invoice_queue')->find($queueId);

        if ($cert === null) {
            throw new \InvalidArgumentException("Certificado en cola #{$queueId} no encontrado.");
        }

        if ($cert->status !== 'failed') {
            throw new \LogicException("Solo se pueden reintentar certificados con estado 'failed'.");
        }

        // Resetear estado a pending para que lo procese el siguiente batch
        $this->updateStatus($queueId, 'pending', [
            'retry_count'  => 0,
            'error_message' => null,
        ]);

        // Procesar inmediatamente
        $certificateData = $this->prepareCertificateData($cert);
        $result = $this->invoiceService->createInvoice($certificateData);

        $this->updateStatus($queueId, 'success', [
            'siigo_invoice_id' => $result['id'] ?? null,
            'siigo_response'   => json_encode($result),
            'retry_count'      => 0,
            'error_message'    => null,
        ]);

        return $result;
    }

    // ── Helpers privados ──────────────────────────────────────

    /**
     * Prepara la estructura de datos que espera InvoiceService.
     */
    private function prepareCertificateData(object $cert): array
    {
        return [
            'policy_id' => $cert->policy_id,
            'date'      => $cert->certificate_date ?? date('Y-m-d'),
            'customer'  => json_decode($cert->customer, true),
            'items'     => json_decode($cert->items, true),
            'payments'  => json_decode($cert->payments ?? '[]', true),
        ];
    }

    /**
     * Actualiza el estado y campos opcionales de un registro en la cola.
     */
    private function updateStatus(int $queueId, string $status, array $fields = []): void
    {
        $update = array_merge([
            'status'     => $status,
            'updated_at' => now(),
        ], $fields);

        DB::table('invoice_queue')
            ->where('id', $queueId)
            ->update($update);
    }
}
