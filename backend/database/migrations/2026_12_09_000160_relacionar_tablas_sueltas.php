<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ninguna tabla del negocio queda "suelta" en el diagrama de la base de datos:
 *  - enlaces_pago  → pedidos / cotizaciones (a qué pago pertenece cada QR)
 *  - configuraciones → users (quién cambió cada parámetro por última vez)
 *  - carrusel      → users (quién subió o editó cada imagen del inicio)
 * (migrations es la tabla interna de Laravel que registra las migraciones: no es del negocio.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enlaces_pago', function (Blueprint $t) {
            $t->foreignId('pedido_id')->nullable()->after('codigo')->constrained('pedidos')->cascadeOnDelete();
            $t->foreignId('cotizacion_id')->nullable()->after('pedido_id')->constrained('cotizaciones')->cascadeOnDelete();
        });
        Schema::table('configuraciones', function (Blueprint $t) {
            $t->foreignId('actualizado_por')->nullable()->after('valor')->constrained('users')->nullOnDelete();
        });
        Schema::table('carrusel', function (Blueprint $t) {
            $t->foreignId('actualizado_por')->nullable()->after('activo')->constrained('users')->nullOnDelete();
        });

        // Datos que ya existen: se enlazan por el código y al primer administrador
        DB::table('enlaces_pago')->orderBy('id')->each(function ($e) {
            DB::table('enlaces_pago')->where('id', $e->id)->update([
                'pedido_id' => DB::table('pedidos')->where('codigo', $e->codigo)->value('id'),
                'cotizacion_id' => DB::table('cotizaciones')->where('codigo', $e->codigo)->value('id'),
            ]);
        });
        $admin = DB::table('users')->where('rol', 'admin')->orderBy('id')->value('id');
        if ($admin) {
            DB::table('configuraciones')->whereNull('actualizado_por')->update(['actualizado_por' => $admin]);
            DB::table('carrusel')->whereNull('actualizado_por')->update(['actualizado_por' => $admin]);
        }

        if (DB::getDriverName() === 'pgsql') {
            // Un enlace es de un pedido o de una cotización, nunca de los dos
            DB::statement('ALTER TABLE enlaces_pago ADD CONSTRAINT enlaces_pago_un_destino CHECK (num_nonnulls(pedido_id, cotizacion_id) <= 1)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE enlaces_pago DROP CONSTRAINT IF EXISTS enlaces_pago_un_destino');
        }
        Schema::table('carrusel', fn (Blueprint $t) => $t->dropConstrainedForeignId('actualizado_por'));
        Schema::table('configuraciones', fn (Blueprint $t) => $t->dropConstrainedForeignId('actualizado_por'));
        Schema::table('enlaces_pago', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cotizacion_id');
            $t->dropConstrainedForeignId('pedido_id');
        });
    }
};
