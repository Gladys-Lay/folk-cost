<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cotizaciones, pedidos (alquiler y confección), prendas asignadas, materiales, historial, cobros e inventario.
return new class extends Migration
{
    public function up(): void
    {
        // Cotizaciones de confección: el cliente pide, el taller calcula/ajusta y la envía, el cliente acepta o rechaza
        // Fiestas y entradas folklóricas (Gran Poder, Carnaval de Oruro, entradas universitarias...)
        Schema::create('eventos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->date('fecha_inicio');
            $table->date('fecha_fin')->nullable();
            $table->string('ciudad', 80);
            $table->string('lugar', 160)->nullable();
            $table->text('descripcion')->nullable();
            $table->string('imagen')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->index('fecha_inicio');
        });

        Schema::create('cotizaciones', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();              // COT-2026-0001
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vestimenta_id')->constrained('vestimentas')->restrictOnDelete();
            $table->string('nombre_grupo', 120)->nullable();     // fraternidad, bloque, colegio...
            $table->string('evento', 120)->nullable();
            $table->string('grupo', 8);                          // grande (24 o más) | pequeno
            $table->unsignedSmallInteger('cantidad');
            $table->json('tallas');
            $table->json('elecciones')->nullable();              // materiales elegidos por el cliente
            $table->json('calculo');                             // detalle del cálculo (materiales, mano de obra, recargos)
            $table->decimal('precio_calculado', 10, 2);          // por prenda, según el sistema
            $table->decimal('ajuste', 10, 2)->default(0);        // por prenda: + recargo / − descuento del taller
            $table->decimal('precio_unitario', 10, 2);           // precio final por prenda
            $table->decimal('monto_total', 12, 2);
            $table->date('fecha_requerida');
            $table->text('notas_cliente')->nullable();
            $table->text('mensaje_taller')->nullable();          // lo que el taller le escribe al enviar la cotización
            $table->string('estado', 12)->default('solicitada'); // solicitada | enviada | aceptada | rechazada | vencida
            $table->date('valida_hasta')->nullable();
            $table->timestamp('enviada_en')->nullable();
            $table->timestamp('respondida_en')->nullable();
            $table->timestamp('cita_en')->nullable();                 // cita en el taller para ver detalles (modelos, telas, tallas)
            $table->string('cita_estado', 12)->nullable();            // pendiente | atendida | no_asistio
            $table->decimal('adelanto_monto', 12, 2)->nullable();     // adelanto pagado por QR
            $table->timestamp('adelanto_en')->nullable();
            $table->string('adelanto_comprobante')->nullable();       // foto del pago (disco privado)
            $table->timestamps();

            $table->index(['estado', 'created_at']);
        });

        // Pedidos: ALQUILER de trajes disponibles o CONFECCIÓN (nace de una cotización aceptada)
        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();              // ALQ-2026-0001 | CON-2026-0001
            $table->string('tipo', 12)->default('alquiler');     // alquiler | confeccion
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('vestimenta_id')->constrained('vestimentas')->restrictOnDelete();
            $table->foreignId('cotizacion_id')->nullable()->unique()->constrained('cotizaciones')->nullOnDelete();
            $table->string('grupo', 8);                          // grande (24 o más prendas) | pequeno
            $table->unsignedTinyInteger('salida')->nullable();   // alquiler: 1, 2 o 3 (3 = tercera o más)
            $table->string('nombre_grupo', 120)->nullable();
            $table->string('evento', 120)->nullable();
            $table->foreignId('evento_id')->nullable()->constrained('eventos')->nullOnDelete();
            $table->foreignId('tienda_id')->nullable()->constrained('tiendas')->nullOnDelete();
            $table->unsignedSmallInteger('cantidad');
            $table->json('tallas');                              // {"S": 4, "M": 10} o {"6": 3, "8": 2}
            // Precios por prenda, guardados al momento de pedir
            $table->decimal('precio_flete', 10, 2)->default(0);  // alquiler según la salida
            $table->decimal('costo_materiales', 10, 2)->default(0);
            $table->decimal('costo_mano_obra', 10, 2)->default(0);
            $table->decimal('recargo_grupo', 10, 2)->default(0);
            $table->decimal('ajuste', 10, 2)->default(0);
            $table->decimal('precio_unitario', 10, 2);
            $table->json('precios_tallas')->nullable();         // precio por prenda de cada talla {"S": 60, "XL": 70}
            $table->decimal('descuento', 12, 2)->default(0);     // oferta aplicada
            $table->decimal('monto_total', 12, 2);
            $table->decimal('comision_porcentaje', 5, 4)->default(0); // comisión de la tienda afiliada
            $table->decimal('comision', 12, 2)->default(0);
            $table->timestamp('reserva_confirmada_en')->nullable(); // el cliente confirmó con el código OTP
            $table->string('comprobante')->nullable();           // foto del pago por QR que sube el cliente
            $table->timestamp('comprobante_en')->nullable();
            $table->string('recibido_por', 120)->nullable();     // quién recogió los trajes (registro de entrega)
            $table->timestamp('cita_en')->nullable();            // cita para recoger, que el cliente fija al finalizar
            $table->decimal('recargo_atraso', 12, 2)->default(0); // 15 % si devolvió los trajes tarde
            $table->date('fecha_entrega');                       // alquiler: recojo · confección: entrega
            $table->date('fecha_devolucion')->nullable();        // solo alquiler
            $table->string('estado', 15)->default('pendiente');  // pendiente | reservado | en_confeccion | listo | entregado | devuelto | cancelado
            $table->text('notas_cliente')->nullable();
            $table->text('notas_taller')->nullable();
            $table->timestamp('reservado_en')->nullable();
            $table->timestamp('entregado_en')->nullable();
            $table->timestamp('devuelto_en')->nullable();
            $table->timestamps();

            $table->index(['tipo', 'estado', 'created_at']);
            $table->index(['grupo', 'estado']);
        });

        // Prendas físicas asignadas a cada flete (se apartan al reservar)
        Schema::create('pedido_prendas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('prenda_id')->constrained('prendas')->restrictOnDelete();
            $table->unsignedSmallInteger('salida');              // número de salida de la prenda en este flete
            $table->timestamps();

            $table->unique(['pedido_id', 'prenda_id']);
        });

        Schema::create('pedido_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materiales')->restrictOnDelete();
            $table->string('componente', 60);
            $table->decimal('cantidad', 10, 2);         // por prenda
            $table->decimal('precio_unitario', 10, 2);
            $table->decimal('subtotal', 10, 2);         // por prenda
            $table->timestamps();
        });

        Schema::create('pedido_estados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('estado', 20);
            $table->string('comentario', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // quién lo registró
            $table->string('tipo', 10)->default('adelanto'); // adelanto (reserva) | saldo | otro
            $table->decimal('monto', 12, 2);
            $table->string('metodo', 20);               // efectivo | transferencia | qr
            $table->string('referencia', 60)->nullable();
            $table->date('fecha_pago');
            $table->timestamps();

            $table->index('fecha_pago');
        });

        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained('materiales')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->string('tipo', 10);                 // entrada | salida | ajuste
            $table->decimal('cantidad', 10, 2);
            $table->decimal('stock_resultante', 10, 2);
            $table->string('motivo', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_inventario');
        Schema::dropIfExists('pagos');
        Schema::dropIfExists('pedido_estados');
        Schema::dropIfExists('pedido_prendas');
        Schema::dropIfExists('pedido_detalles');
        Schema::dropIfExists('pedidos');
        Schema::dropIfExists('cotizaciones');
        Schema::dropIfExists('eventos');
    }
};
