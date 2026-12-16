<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Garantía del alquiler (RF-13): se registra al entregar los trajes y se devuelve al recibirlos.
 * Del documento solo se guarda el TIPO (carnet, factura de agua/luz/gas), nunca su número ni sus datos (RNF-05).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('garantias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->unique()->constrained('pedidos')->cascadeOnDelete();
            $table->string('tipo_documento', 25);
            $table->string('objetos_dejados', 255)->nullable();
            $table->decimal('monto_efectivo', 10, 2)->default(0);
            $table->string('observaciones', 255)->nullable();
            $table->timestamp('registrada_en');
            $table->foreignId('registrada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('devuelta_en')->nullable();
            $table->foreignId('devuelta_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Restricciones CHECK en PostgreSQL (las pruebas rápidas usan SQLite en memoria)
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement("ALTER TABLE garantias ADD CONSTRAINT garantias_tipo_documento_check CHECK (tipo_documento IN
            ('carnet','factura_agua','factura_luz','factura_gas','carnet_factura_agua','carnet_factura_luz','carnet_factura_gas','ninguno'))");
        DB::statement('ALTER TABLE garantias ADD CONSTRAINT garantias_monto_check CHECK (monto_efectivo >= 0)');
        DB::statement('ALTER TABLE garantias ADD CONSTRAINT garantias_devolucion_check CHECK (devuelta_en IS NULL OR devuelta_en >= registrada_en)');
        // Una garantía sin documento, sin objetos y sin dinero no garantiza nada
        DB::statement("ALTER TABLE garantias ADD CONSTRAINT garantias_algo_dejado_check CHECK (tipo_documento <> 'ninguno' OR monto_efectivo > 0 OR coalesce(trim(objetos_dejados), '') <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('garantias');
    }
};
