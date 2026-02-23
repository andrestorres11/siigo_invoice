<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\CertificateProcessingService;

/**
 * ProcessInvoices
 *
 * Comando Artisan que ejecuta el procesamiento por lotes de certificados
 * pendientes en la cola invoice_queue.
 *
 * Uso:
 *   php artisan siigo:process-invoices
 *
 * En producción se ejecuta cada 30 segundos vía Laravel Scheduler:
 *   * * * * * php artisan schedule:run   (en crontab)
 *   → El Scheduler lo invoca cada 30 segundos con runEvery()
 */
class ProcessInvoices extends Command
{
    protected $signature   = 'siigo:process-invoices';
    protected $description = 'Procesa el lote actual de certificados pendientes y genera facturas en Siigo.';

    public function __construct(
        private CertificateProcessingService $processingService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info('Iniciando procesamiento de certificados pendientes…');

        $summary = $this->processingService->processBatch();

        $this->table(
            ['Total', 'Exitosos', 'Fallidos', 'Pendientes (retry)'],
            [[$summary['total'], $summary['success'], $summary['failed'], $summary['skipped']]]
        );

        if ($summary['total'] === 0) {
            $this->info('No hay certificados pendientes en esta iteración.');
        } else {
            $this->info("Procesamiento completado. {$summary['success']} exitoso(s), {$summary['failed']} fallido(s).");
        }

        return self::SUCCESS;
    }
}
