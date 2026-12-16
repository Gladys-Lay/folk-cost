<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 1) Adelanto de confección revisado por el taller: el cliente envía el comprobante (o el banco avisa el pago)
 *    y la cotización queda "en revisión" hasta que el administrador lo acepta; recién ahí se crea/confirma el pedido.
 * 2) Enlaces de pago opacos: el QR lleva /pago/{token} (aleatorio) en vez del código del pedido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cotizaciones', function (Blueprint $t) {
            $t->timestamp('adelanto_enviado_en')->nullable()->after('adelanto_comprobante');
            $t->string('adelanto_referencia', 80)->nullable()->after('adelanto_enviado_en');
            $t->string('adelanto_motivo_rechazo', 255)->nullable()->after('adelanto_referencia');
        });

        Schema::create('enlaces_pago', function (Blueprint $t) {
            $t->id();
            $t->string('token', 20)->unique();
            $t->string('codigo', 40);
            $t->string('concepto', 1)->default('');
            $t->date('vence');
            $t->timestamps();
            $t->unique(['codigo', 'concepto', 'vence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enlaces_pago');
        Schema::table('cotizaciones', function (Blueprint $t) {
            $t->dropColumn(['adelanto_enviado_en', 'adelanto_referencia', 'adelanto_motivo_rechazo']);
        });
    }
};
