<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El taller revisa cada comprobante del pago por QR antes de aprobar la reserva:
 * pendiente (por verificar) → aprobado (se registra el adelanto) o rechazado (comprobante falso o incorrecto).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->string('comprobante_estado', 12)->nullable()->after('comprobante_en');
            $table->string('comprobante_motivo', 255)->nullable()->after('comprobante_estado');
            $table->timestamp('comprobante_revisado_en')->nullable()->after('comprobante_motivo');
        });
        // Los comprobantes que ya existían: si el pedido ya tiene pagos, quedan aprobados; si no, por verificar
        DB::table('pedidos')->whereNotNull('comprobante')->whereExists(fn ($q) => $q->from('pagos')->whereColumn('pagos.pedido_id', 'pedidos.id'))
            ->update(['comprobante_estado' => 'aprobado']);
        DB::table('pedidos')->whereNotNull('comprobante')->whereNull('comprobante_estado')->update(['comprobante_estado' => 'pendiente']);
    }

    public function down(): void
    {
        Schema::table('pedidos', fn (Blueprint $table) => $table->dropColumn(['comprobante_estado', 'comprobante_motivo', 'comprobante_revisado_en']));
    }
};
