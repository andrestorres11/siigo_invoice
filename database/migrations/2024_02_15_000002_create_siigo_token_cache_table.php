<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla de caché del token de Siigo.
 *
 * Reemplaza Redis como mecanismo de persistencia del access_token.
 * Requiere únicamente MariaDB/MySQL — sin dependencias externas.
 *
 * Estructura simple de clave/valor con expiración:
 *   key        → identificador del token (sigio_access_token)
 *   value      → el access_token en texto plano
 *   expires_at → timestamp de expiración (TTL configurado en .env)
 *   updated_at → última vez que se refrescó el token
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('siigo_token_cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value');
            $table->timestamp('expires_at');
            $table->timestamp('updated_at')->useCurrent();

            $table->index('expires_at'); // Para purgas periódicas de tokens expirados
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('siigo_token_cache');
    }
};
