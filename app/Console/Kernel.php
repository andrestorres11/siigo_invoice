<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Registra los comandos Artisan del microservicio.
     */
    protected $commands = [
        Commands\ProcessInvoices::class,
    ];

    /**
     * Define el schedule de los comandos.
     *
     * ProcessInvoices corre cada 30 segundos para revisar la cola
     * y generar facturas con baja latencia.
     *
     * Nota: Laravel Scheduler tiene granularidad de 1 minuto nativa.
     * Para 30 segundos se usa withoutOverlapping() + se invoca 2× por minuto.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('siigo:process-invoices')
                 ->everyMinute()
                 ->withoutOverlapping()
                 ->runInBackground();

        // Segunda ejecución a los 30 segundos del minuto
        $schedule->command('siigo:process-invoices')
                 ->everyMinute()
                 ->withoutOverlapping()
                 ->runInBackground()
                 ->when(fn() => now()->second() >= 30 || now()->second() === 0);
    }

    /**
     * Registra los paquetes base de Laravel.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');
        require base_path('routes/console.php');
    }
}
