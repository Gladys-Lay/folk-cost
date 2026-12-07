<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Datos del negocio (Configuración) y consultas que llegan desde el formulario de Contacto.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuraciones', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 60)->unique();
            $table->text('valor')->nullable();
            $table->timestamps();
        });

        Schema::create('consultas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nombre', 120);
            $table->string('email', 150);
            $table->string('telefono', 20)->nullable();
            $table->string('asunto', 30);                 // alquiler | confeccion | ninos | otro
            $table->text('mensaje');
            $table->string('estado', 12)->default('nueva'); // nueva | atendida
            $table->text('respuesta')->nullable();
            $table->timestamp('atendida_en')->nullable();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
        });
    
        // Imágenes del carrusel de la página principal
        Schema::create('carrusel', function (Blueprint $table) {
            $table->id();
            $table->string('imagen');
            $table->string('titulo', 100);
            $table->string('subtitulo', 200)->nullable();
            $table->string('boton', 40)->nullable();
            $table->string('enlace', 200)->nullable();           // ruta interna, ej. /catalogo?tipo=Niño
            $table->unsignedTinyInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        // Equipos de confianza del administrador (no se pide el código OTP otra vez en ese equipo)
        Schema::create('dispositivos_confianza', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('huella', 64);                        // hash del identificador del navegador
            $table->string('navegador', 120)->nullable();
            $table->timestamp('ultimo_uso')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'huella']);
        });
    }


    public function down(): void
    {
        Schema::dropIfExists('dispositivos_confianza');
        Schema::dropIfExists('carrusel');
        Schema::dropIfExists('consultas');
        Schema::dropIfExists('configuraciones');
    }
};
