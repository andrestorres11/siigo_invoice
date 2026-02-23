<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\InvoiceService;
use App\Services\CertificateProcessingService;
use App\Exceptions\SiigoApiException;

/**
 * InvoiceController
 *
 * Expone los endpoints que la aplicación principal Laravel consume para:
 *   - Ingresar certificados a la cola de procesamiento (POST /api/invoices/queue).
 *   - Consultar el estado de una factura generada (GET /api/invoices/{id}).
 *   - Crear notas de crédito para anulación (POST /api/invoices/{id}/credit-note).
 *   - Reenviar facturas por mail (POST /api/invoices/{id}/resend).
 *   - Reintentar un certificado fallido (POST /api/invoices/retry/{queueId}).
 */
class InvoiceController extends Controller
{
    public function __construct(
        private InvoiceService              $invoiceService,
        private CertificateProcessingService $processingService
    ) {}

    /**
     * POST /api/invoices/queue
     *
     * Ingresa un certificado de trayecto a la cola de procesamiento.
     * No crea la factura inmediatamente; espera al batch processor.
     *
     * Body esperado:
     * {
     *   "policy_id": "POL-12345",
     *   "certificate_date": "2024-02-15",
     *   "customer": { ... },   // Estructura de cliente Siigo
     *   "items': [ ... ],      // Items para la factura
     *   "payments": [ ... ]    // Opcional; se calcula automáticamente
     * }
     */
    public function queue(Request $request): JsonResponse
    {
        
        $data = $request->validate([
            'policy_id'        => ['required', 'string'],
            'certificate_date' => ['required', 'date'],
            'customer'    => ['required', 'array'],
            'items'       => ['required', 'array', 'min:1'],
            'payments'    => ['nullable', 'array'],
        ]);
        // Verificar duplicado: mismo policy_id que no esté fallido/completado
        $existing = DB::table('invoice_queue')
            ->where('policy_id', $data['policy_id'])
            ->whereIn('status', ['pending', 'processing', 'success'])
            ->first();
        
        if ($existing) {
            return response()->json([
                'message' => 'Este certificado ya está en la cola o fue procesado.',
                'queue_id' => $existing->id,
                'status'   => $existing->status,
            ], 409);
        }

        //se procesa el payment ya que si el cliente no envía el paymentType, el sistema lo asigna automáticamente como "Contado" para evitar errores en Siigo.
        if (empty($data['payments'])) {
            $data['payments'] = [
                [
                    //el payment_type viene del .env, si el cliente no lo envía se asigna automáticamente para evitar errores en Siigo. SIIGO_DEFAULT_PAYMENT_ID
                    'id' => config('siigo.defaults.payment_id', 11009),
                    'value'       => array_reduce($data['items'], fn($sum, $item) => $sum + ($item['quantity'] * $item['price']), 0),
                ]
            ];
        }


        $queueId = DB::table('invoice_queue')->insertGetId([
            'policy_id'        => $data['policy_id'],
            'certificate_date' => $data['certificate_date'],
            'customer'    => json_encode($data['customer']),
            'items'       => json_encode($data['items']),
            'payments'    => json_encode($data['payments'] ?? []),
            'status'           => 'pending',
            'retry_count'      => 0,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        Log::info('Certificado encolado para facturación.', [
            'queue_id'  => $queueId,
            'policy_id' => $data['policy_id'],
        ]);

        return response()->json([
            'message'  => 'Certificado encolado exitosamente.',
            'queue_id' => $queueId,
            'status'   => 'pending',
        ], 201);
    }

    /**
     * GET /api/invoices/queue/{queueId}
     *
     * Obtiene el estado actual de un certificado en la cola.
     */
    public function getQueueStatus(int $queueId): JsonResponse
    {   
        $item = DB::table('invoice_queue')->find($queueId);

        if ($item === null) {
            return response()->json(['error' => 'Registro no encontrado.'], 404);
        }

        return response()->json([
            'queue_id'         => $item->id,
            'policy_id'        => $item->policy_id,
            'status'           => $item->status,
            'siigo_invoice_id' => $item->siigo_invoice_id,
            'error_message'    => $item->error_message,
            'retry_count'      => $item->retry_count,
            'created_at'       => $item->created_at,
            'updated_at'       => $item->updated_at,
        ]);
    }

    /**
     * GET /api/invoices/siigo/{siigoInvoiceId}
     *
     * Consulta directamente a Siigo el estado de una factura.
     */
    public function getSiigoInvoice(string $siigoInvoiceId): JsonResponse
    {
        try {
            $invoice = $this->invoiceService->getInvoice($siigoInvoiceId);
            return response()->json($invoice);

        } catch (SiigoApiException $e) {
            return response()->json([
                'error'   => 'No se pudo obtener la factura de Siigo.',
                'detail'  => $e->getMessage(),
            ], $e->getStatusCode() ?: 500);
        }
    }

    /**
     * POST /api/invoices/{siigoInvoiceId}/credit-note
     *
     * Crea una nota de crédito para anular una factura.
     *
     * Body:
     * {
     *   "items": [ ... ],
     *   "date": "2024-02-20",
     *   "payments": [ ... ]  // Opcional
     * }
     */
    public function createCreditNote(Request $request, string $siigoInvoiceId): JsonResponse
    {
        $data = $request->validate([
            'items'    => ['required', 'array', 'min:1'],
            'date'     => ['required', 'date'],
            'payments' => ['nullable', 'array'],
        ]);

        try {
            $result = $this->invoiceService->createCreditNote(
                invoiceId: $siigoInvoiceId,
                items:     $data['items'],
                date:      $data['date'],
                payments:  $data['payments'] ?? [],
            );

            return response()->json([
                'message'        => 'Nota de crédito creada exitosamente.',
                'credit_note_id' => $result['id'] ?? null,
                'details'        => $result,
            ]);

        } catch (SiigoApiException $e) {
            return response()->json([
                'error'  => 'Error al crear nota de crédito.',
                'detail' => $e->getMessage(),
            ], $e->getStatusCode() ?: 500);
        }
    }

    /**
     * POST /api/invoices/{siigoInvoiceId}/resend
     *
     * Reenvía una factura por correo electrónico.
     *
     * Body:
     * {
     *   "mail_to": "cliente@email.com",
     *   "copy_to": ["copia1@email.com", "copia2@email.com"]
     * }
     */
    public function resendInvoice(Request $request, string $siigoInvoiceId): JsonResponse
    {
        $data = $request->validate([
            'mail_to' => ['required', 'email'],
            'copy_to' => ['nullable', 'array'],
        ]);

        try {
            $result = $this->invoiceService->resendInvoiceByMail(
                invoiceId: $siigoInvoiceId,
                mailTo:    $data['mail_to'],
                copyTo:    $data['copy_to'] ?? [],
            );

            return response()->json([
                'message' => 'Factura reenviada exitosamente.',
                'details' => $result,
            ]);

        } catch (SiigoApiException $e) {
            return response()->json([
                'error'  => 'Error al reenviar factura.',
                'detail' => $e->getMessage(),
            ], $e->getStatusCode() ?: 500);
        }
    }

    /**
     * POST /api/invoices/retry/{queueId}
     *
     * Reintenta manualmente un certificado que falló.
     */
    public function retry(int $queueId): JsonResponse
    {
        try {
            $result = $this->processingService->retryById($queueId);

            return response()->json([
                'message'        => 'Reintento exitoso.',
                'siigo_invoice'  => $result['id'] ?? null,
                'details'        => $result,
            ]);

        } catch (SiigoApiException $e) {
            return response()->json([
                'error'  => 'Error en el reintento.',
                'detail' => $e->getMessage(),
            ], $e->getStatusCode() ?: 500);

        } catch (\InvalidArgumentException | \LogicException $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }
}
