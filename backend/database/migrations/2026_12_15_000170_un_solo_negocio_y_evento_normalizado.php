<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1) Un solo negocio (como dice el informe: cada tienda de la zona Los Andes usa su propio sistema).
 *    Se quitan las "tiendas afiliadas", la tabla danza_tienda y la comisión por pedido. Los datos
 *    del negocio (nombre, dirección, QR de pago) siguen en la tabla configuraciones.
 * 2) Evento sin datos repetidos: un pedido o una cotización apunta a un evento del calendario
 *    (evento_id) O, si el evento no está registrado, guarda su nombre en otro_evento. Nunca ambos.
 */
return new class extends Migration
{
    public function up(): void
    {
        $pg = DB::getDriverName() === 'pgsql';

        // ---------- 1) Un solo negocio ----------
        if ($pg) {
            DB::statement('ALTER TABLE pedidos DROP CONSTRAINT IF EXISTS chk_pedidos_comision');
        }
        Schema::table('pedidos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('tienda_id');
            $t->dropColumn(['comision_porcentaje', 'comision']);
        });
        if ($pg) {
            DB::statement('ALTER TABLE pedidos ADD CONSTRAINT chk_pedidos_descuentos CHECK (descuento >= 0 AND recargo_atraso >= 0)');
        }
        Schema::table('vestimentas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('tienda_id');
        });
        Schema::dropIfExists('danza_tienda');
        Schema::dropIfExists('tiendas');

        // ---------- 2) Evento normalizado ----------
        Schema::table('cotizaciones', function (Blueprint $t) {
            $t->foreignId('evento_id')->nullable()->after('nombre_grupo')->constrained('eventos')->nullOnDelete();
        });
        $eventos = DB::table('eventos')->pluck('id', 'nombre')->mapWithKeys(fn ($id, $n) => [mb_strtolower(trim($n)) => $id]);
        foreach (['pedidos', 'cotizaciones'] as $tabla) {
            DB::table($tabla)->select('id', 'evento', 'evento_id')->orderBy('id')->each(function ($f) use ($tabla, $eventos) {
                $id = $f->evento_id ?: ($f->evento ? ($eventos[mb_strtolower(trim($f->evento))] ?? null) : null);
                DB::table($tabla)->where('id', $f->id)->update(['evento_id' => $id, 'evento' => $id ? null : $f->evento]);
            });
            Schema::table($tabla, fn (Blueprint $t) => $t->renameColumn('evento', 'otro_evento'));
            if ($pg) {
                DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT chk_{$tabla}_un_evento CHECK (num_nonnulls(evento_id, otro_evento) <= 1)");
                DB::statement("COMMENT ON COLUMN {$tabla}.otro_evento IS 'Nombre del evento solo si no está en el calendario (eventos); si lo está, se usa evento_id'");
            }
        }
    }

    public function down(): void
    {
        $pg = DB::getDriverName() === 'pgsql';
        foreach (['pedidos', 'cotizaciones'] as $tabla) {
            if ($pg) {
                DB::statement("ALTER TABLE {$tabla} DROP CONSTRAINT IF EXISTS chk_{$tabla}_un_evento");
            }
            Schema::table($tabla, fn (Blueprint $t) => $t->renameColumn('otro_evento', 'evento'));
        }
        Schema::table('cotizaciones', fn (Blueprint $t) => $t->dropConstrainedForeignId('evento_id'));

        Schema::create('tiendas', function (Blueprint $t) {
            $t->id();
            $t->string('nombre', 120)->unique();
            $t->string('giro', 120);
            $t->text('descripcion')->nullable();
            $t->string('direccion', 200);
            $t->string('ciudad', 80)->default('La Paz');
            $t->string('telefono', 8);
            $t->string('telefono_fijo', 20)->nullable();
            $t->string('correo', 150)->nullable();
            $t->string('mapa_url', 500)->nullable();
            $t->string('horario', 120)->nullable();
            $t->string('foto')->nullable();
            $t->string('qr_pago')->nullable();
            $t->string('titular_qr', 120)->nullable();
            $t->decimal('comision', 5, 4)->default(0);
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });
        Schema::create('danza_tienda', function (Blueprint $t) {
            $t->foreignId('danza_id')->constrained('danzas')->cascadeOnDelete();
            $t->foreignId('tienda_id')->constrained('tiendas')->cascadeOnDelete();
            $t->primary(['danza_id', 'tienda_id']);
        });
        Schema::table('vestimentas', fn (Blueprint $t) => $t->foreignId('tienda_id')->nullable()->constrained('tiendas')->nullOnDelete());
        if ($pg) {
            DB::statement('ALTER TABLE pedidos DROP CONSTRAINT IF EXISTS chk_pedidos_descuentos');
        }
        Schema::table('pedidos', function (Blueprint $t) {
            $t->foreignId('tienda_id')->nullable()->constrained('tiendas')->nullOnDelete();
            $t->decimal('comision_porcentaje', 5, 4)->default(0);
            $t->decimal('comision', 12, 2)->default(0);
        });
    }
};
