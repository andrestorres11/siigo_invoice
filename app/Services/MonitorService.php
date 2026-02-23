<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/**
 * MonitorService
 *
 * Provee datos agregados para el panel de monitoreo.
 * Consumido por MonitorController (API → Angular).
 *
 * Datos expuestos:
 * - Resumen de estados (pending, processing, success, failed).
 * - Actividad reciente (últimas N facturas generadas).
 * - Novedades (certificados fallidos con detalle de error).
 * - Métricas del período (por día, semana, mes).
 */
class MonitorService
{
    /**
     * Resumen general de la cola de facturas.
     *
     * @return array  ['pending' => int, 'processing' => int, 'success' => int, 'failed' => int, 'total' => int]
     */
    public function getSummary(): array
    {
        $counts = DB::table('invoice_queue')
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        return [
            'pending'    => (int) ($counts['pending']->count    ?? 0),
            'processing' => (int) ($counts['processing']->count ?? 0),
            'success'    => (int) ($counts['success']->count    ?? 0),
            'failed'     => (int) ($counts['failed']->count     ?? 0),
            'total'      => DB::table('invoice_queue')->count(),
        ];
    }

    /**
     * Actividad reciente: últimos N registros procesados (success o failed).
     *
     * @param  int  $limit  Cantidad de registros a retornar.
     * @return Collection
     */
    public function getRecentActivity(int $limit = 20): Collection
    {
        return DB::table('invoice_queue')
            ->whereIn('status', ['success', 'failed'])
            ->select([
                'id',
                'policy_id',
                'status',
                'siigo_invoice_id',
                'error_message',
                'retry_count',
                'created_at',
                'updated_at',
            ])
            ->orderBy('updated_at', 'desc')
            ->limit($limit)
            ->get();
    }

    /**
     * Novedades: certificados que requieren atención (failed o con retries).
     *
     * @return Collection
     */
    public function getIssues(): Collection
    {
        $maxRetries = config('siigo.retry.max_attempts', 3);

        return DB::table('invoice_queue')
            ->where(function ($q) use ($maxRetries) {
                $q->where('status', 'failed')
                  ->orWhere(function ($q2) use ($maxRetries) {
                      $q2->where('status', 'pending')
                         ->where('retry_count', '>', 0);
                  });
            })
            ->select([
                'id',
                'policy_id',
                'status',
                'error_message',
                'retry_count',
                'created_at',
                'updated_at',
            ])
            ->orderBy('retry_count', 'desc')
            ->orderBy('updated_at', 'desc')
            ->get();
    }

    /**
     * Métricas por período: cantidad de facturas generadas/fallidas por día.
     *
     * @param  string  $period  'today' | 'week' | 'month'
     * @return array
     */
    public function getMetricsByPeriod(string $period = 'week'): array
    {
        $startDate = match ($period) {
            'today' => now()->startOfDay(),
            'week'  => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            default => now()->startOfWeek(),
        };

        $rows = DB::table('invoice_queue')
            ->where('created_at', '>=', $startDate)
            ->select(
                DB::raw("DATE(created_at) as date"),
                'status',
                DB::raw('COUNT(*) as count')
            )
            ->groupBy(DB::raw("DATE(created_at)"), 'status')
            ->orderBy('date', 'asc')
            ->get();

        // Agrupar por fecha
        $metrics = [];
        foreach ($rows as $row) {
            $date = $row->date;
            if (!isset($metrics[$date])) {
                $metrics[$date] = ['date' => $date, 'success' => 0, 'failed' => 0, 'pending' => 0];
            }
            if (isset($metrics[$date][$row->status])) {
                $metrics[$date][$row->status] = (int) $row->count;
            }
        }

        return array_values($metrics);
    }

    /**
     * Detalle completo de un certificado en la cola.
     *
     * @param  int  $queueId
     * @return object|null
     */
    public function getQueueItemDetail(int $queueId): ?object
    {
        return DB::table('invoice_queue')->find($queueId);
    }
}
