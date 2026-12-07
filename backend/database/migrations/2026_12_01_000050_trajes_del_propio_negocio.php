<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Folk Cost lo contrata una tienda para sí misma: el cliente ya no elige tienda.
 * Todos los trajes quedan como del propio negocio (cobran con el QR del negocio).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('vestimentas')->whereNotNull('tienda_id')->update(['tienda_id' => null]);
    }

    public function down(): void
    {
        // No se puede saber a qué tienda pertenecía cada traje.
    }
};
