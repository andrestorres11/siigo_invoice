<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\MonitorService;

/**
 * MonitorController
 *
 * Expone los endpoints del panel de monitoreo que consume el frontend Angular.
 *
 * Rutas:
 *   GET  /api/monitor/summary        → Resumen de estados
 *   GET  /api/monitor/activity       → Actividad reciente
 *   GET  /api/monitor/issues         → Novedades / problemas
 *   GET  /api/monitor/metrics        → Métricas por período
 *   GET  /api/monitor/detail/{id}    → Detalle de un item
 */
class MonitorController extends Controller
{
    public function __construct(
        private MonitorService $monitorService
    ) {}

    /**
     * GET /api/monitor/summary
     *
     * Retorna el conteo de certificados por estado.
     *
     * Response:
     * {
     *   "pending": 5,
     *   "processing": 1,
     *   "success": 42,
     *   "failed": 3,
     *   "total": 51
     * }
     */
    public function summary(): JsonResponse
    {
        return response()->json($this->monitorService->getSummary());
    }

    /**
     * GET /api/monitor/activity?limit=20
     *
     * Últimas facturas procesadas (exitosas o fallidas).
     */
    public function activity(Request $request): JsonResponse
    {
        $limit = (int) $request->query('limit', 20);
        $limit = min(max($limit, 1), 100); // Limitar entre 1 y 100

        $activity = $this->monitorService->getRecentActivity($limit);

        return response()->json([
            'data'  => $activity,
            'total' => $activity->count(),
        ]);
    }

    /**
     * GET /api/monitor/issues
     *
     * Certificados que requieren atención (fallidos o en retry).
     */
    public function issues(): JsonResponse
    {
        return response()->json([
            'data' => $this->monitorService->getIssues(),
        ]);
    }

    /**
     * GET /api/monitor/metrics?period=week
     *
     * Métricas por período: today | week | month
     */
    public function metrics(Request $request): JsonResponse
    {
        $period = $request->query('period', 'week');

        if (!in_array($period, ['today', 'week', 'month'])) {
            return response()->json(['error' => 'Período no válido. Use: today, week, month.'], 400);
        }

        return response()->json([
            'period' => $period,
            'data'   => $this->monitorService->getMetricsByPeriod($period),
        ]);
    }

    /**
     * GET /api/monitor/detail/{queueId}
     *
     * Detalle completo de un certificado en la cola.
     */
    public function detail(int $queueId): JsonResponse
    {
        $item = $this->monitorService->getQueueItemDetail($queueId);

        if ($item === null) {
            return response()->json(['error' => 'Registro no encontrado.'], 404);
        }

        return response()->json([
            'id'               => $item->id,
            'policy_id'        => $item->policy_id,
            'status'           => $item->status,
            'siigo_invoice_id' => $item->siigo_invoice_id,
            'error_message'    => $item->error_message,
            'retry_count'      => $item->retry_count,
            'customer_data'    => json_decode($item->customer_data, true),
            'items_data'       => json_decode($item->items_data, true),
            'siigo_response'   => json_decode($item->siigo_response, true),
            'created_at'       => $item->created_at,
            'updated_at'       => $item->updated_at,
        ]);
    }
}
