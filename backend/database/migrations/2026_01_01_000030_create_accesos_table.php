<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 | Bitácora de accesos: cada vez que alguien entra a la web (o lo intenta).
 |  - ingreso_en / salida_en: a qué hora entró y a qué hora salió.
 |  - tipo_salida: cómo terminó (cerró sesión, cerró la página, por inactividad...).
 |  - resultado: exitoso | fallido (contraseña incorrecta) | bloqueado (cuenta desactivada).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accesos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('token_id')->nullable()->constrained('personal_access_tokens')->nullOnDelete();
            $table->string('email', 150);                       // correo con el que intentó entrar
            $table->string('resultado', 15);                    // exitoso | fallido | bloqueado
            $table->string('metodo', 20)->default('contrasena');// contrasena | sesion_recordada
            $table->string('navegador', 80)->nullable();        // "Chrome · Windows"
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('ingreso_en');
            $table->timestamp('ultima_actividad_en')->nullable();
            $table->timestamp('salida_en')->nullable();
            $table->string('tipo_salida', 25)->nullable();      // cerrar_sesion | cierre_pagina | inactividad | contrasena_cambiada | cuenta_desactivada
            $table->timestamps();

            $table->index(['ingreso_en']);
            $table->index(['user_id', 'ingreso_en']);
            $table->index(['resultado', 'ingreso_en']);
        });

        // Quién cambió su contraseña, cómo y cuándo
        Schema::create('cambios_contrasena', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('metodo', 15);            // perfil (desde Mi cuenta) | recuperacion (con código por correo)
            $table->string('navegador', 80)->nullable();
            $table->timestamp('cambiado_en');
            $table->timestamps();

            $table->index('cambiado_en');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cambios_contrasena');
        Schema::dropIfExists('accesos');
    }
};
