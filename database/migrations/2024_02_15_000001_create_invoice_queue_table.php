<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: invoice_queue
 *
 * Tabla principal de la cola de procesamiento.
 * Cada fila representa un certificado de trayecto que debe (o ya fue) convertido en factura Siigo.
 *
 * Estados del flujo:
 *   pending → processing → success
 *                        → failed (con retry_count < max → vuelve a pending)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_queue', function (Blueprint $table) {
            $table->id();

            // ── Referencia al certificado original ──
            $table->string('policy_id')->comment('ID de la póliza en la app principal');
            $table->date('certificate_date')->nullable()->comment('Fecha del certificado de trayecto');

            // ── Datos del certificado (JSON) ──
            $table->json('customer_data')->comment('Datos del cliente en formato Siigo');
            $table->json('items_data')->comment('Items de la factura');
            $table->json('payments_data')->nullable()->comment('Pagos (se calcula auto si está vacío)');

            // ── Estado del procesamiento ──
            $table->enum('status', ['pending', 'processing', 'success', 'failed'])
                  ->default('pending')
                  ->comment('Estado actual en el flujo');
            $table->unsignedInteger('retry_count')->default(0)->comment('Cantidad de reintentos realizados');
            $table->text('error_message')->nullable()->comment('Último error ocurrido');

            // ── Resultado exitoso ──
            $table->string('siigo_invoice_id')->nullable()->comment('UUID de la factura creada en Siigo');
            $table->json('siigo_response')->nullable()->comment('Respuesta completa de Siigo al crear la factura');

            // ── Timestamps ──
            $table->timestamps();

            // ── Índices ──
            $table->index('status');
            $table->index('policy_id');
            $table->index(['status', 'retry_count'], 'idx_pending_retry');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_queue');
    }
};
