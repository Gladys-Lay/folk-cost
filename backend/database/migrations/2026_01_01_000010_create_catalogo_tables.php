<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Catálogo del taller: danzas, materiales (con inventario), vestimentas y la "receta" de materiales de cada una.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('danzas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80)->unique();
            $table->string('region', 80)->nullable();
            $table->text('descripcion')->nullable();
            $table->timestamps();
        });

        Schema::create('materiales', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->string('categoria', 40);     // Tela, Decoración, Pedrería, Bordado, Accesorio
            $table->string('unidad', 20);        // metro, unidad, par, docena, carrete
            $table->decimal('precio_unitario', 10, 2);
            $table->decimal('stock', 10, 2)->default(0);
            $table->decimal('stock_minimo', 10, 2)->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['nombre', 'categoria']);
            $table->index('categoria');
        });

        // Tiendas afiliadas: las registra el administrador (no inician sesión)
        Schema::create('tiendas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120)->unique();
            $table->string('giro', 120);                         // actividad principal: alquiler, confección, alquiler y confección...
            $table->text('descripcion')->nullable();
            $table->string('direccion', 200);
            $table->string('ciudad', 80)->default('La Paz');
            $table->string('telefono', 8);                       // celular de 8 dígitos
            $table->string('telefono_fijo', 20)->nullable();
            $table->string('correo', 150)->nullable();
            $table->string('mapa_url', 500)->nullable();
            $table->string('horario', 120)->nullable();
            $table->string('foto')->nullable();
            $table->string('qr_pago')->nullable();               // imagen del QR bancario para cobrar el 30 %
            $table->string('titular_qr', 120)->nullable();       // a nombre de quién está el QR
            $table->decimal('comision', 5, 4)->default(0.10);    // comisión de Folk Cost por cada alquiler (0.10 = 10 %)
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('danza_tienda', function (Blueprint $table) {
            $table->foreignId('danza_id')->constrained('danzas')->cascadeOnDelete();
            $table->foreignId('tienda_id')->constrained('tiendas')->cascadeOnDelete();
            $table->primary(['danza_id', 'tienda_id']);
        });

        Schema::create('vestimentas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('danza_id')->constrained('danzas')->restrictOnDelete();
            $table->foreignId('tienda_id')->nullable()->constrained('tiendas')->nullOnDelete(); // null = taller Folk Cost
            $table->string('nombre', 150);
            $table->string('tipo', 20);                          // categoría: Mujer | Hombre | Niño | Unisex
            $table->text('descripcion')->nullable();
            $table->string('complejidad', 10)->default('media'); // baja | media | alta
            $table->decimal('costo_mano_obra', 10, 2);
            $table->unsignedSmallInteger('dias_confeccion')->default(7);
            // Precio del alquiler por prenda y por evento, según la salida del traje
            $table->decimal('precio_salida_1', 10, 2);           // 1ra salida (estreno)
            $table->decimal('precio_salida_2', 10, 2);           // 2da salida
            $table->decimal('precio_salida_3', 10, 2);           // 3ra salida o más
            $table->json('recargo_tallas')->nullable();          // Bs extra por talla: {"XL": 10, "L": 5}
            $table->unsignedTinyInteger('oferta')->default(0);   // % de descuento en el alquiler (0 = sin oferta)
            $table->date('oferta_hasta')->nullable();            // último día de la oferta (null = sin fecha límite)
            $table->string('imagen')->nullable();                // foto principal (storage/app/public)
            $table->boolean('destacado')->default(false);        // aparece en "Novedades" de la página principal
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('vestimenta_material', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vestimenta_id')->constrained('vestimentas')->cascadeOnDelete();
            $table->foreignId('material_id')->constrained('materiales')->restrictOnDelete();
            $table->string('componente', 60);                    // Pollera, Blusa, Chaqueta, Máscara...
            $table->decimal('cantidad', 10, 2);                  // por prenda
            $table->boolean('personalizable')->default(false);   // el cliente puede elegir otro material de la misma categoría
            $table->timestamps();
        });

        // Fotos adicionales de cada traje (galería)
        Schema::create('vestimenta_fotos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vestimenta_id')->constrained('vestimentas')->cascadeOnDelete();
            $table->string('archivo');
            $table->unsignedTinyInteger('orden')->default(0);
            $table->timestamps();
        });

        // Cada traje físico que el taller tiene para alquilar (un ejemplar = una prenda con su talla)
        Schema::create('prendas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vestimenta_id')->constrained('vestimentas')->restrictOnDelete();
            $table->string('codigo', 20)->unique();               // CAP-0001
            $table->string('talla', 4);                           // adultos S | M | L | XL · niños 4 | 6 | 8 | 10 | 12 | 14
            $table->unsignedSmallInteger('salidas')->default(0);  // veces que ya salió; la próxima es salidas + 1
            $table->string('estado', 15)->default('disponible');   // disponible | reservada | alquilada | mantenimiento | baja
            $table->string('notas', 255)->nullable();
            $table->timestamps();

            $table->index(['vestimenta_id', 'estado', 'talla']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prendas');
        Schema::dropIfExists('vestimenta_fotos');
        Schema::dropIfExists('vestimenta_material');
        Schema::dropIfExists('vestimentas');
        Schema::dropIfExists('danza_tienda');
        Schema::dropIfExists('tiendas');
        Schema::dropIfExists('materiales');
        Schema::dropIfExists('danzas');
    }
};
