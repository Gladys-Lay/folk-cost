<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 | Sesiones iniciadas (tokens de Laravel Sanctum) y códigos de verificación por correo.
 | Las dos tablas están relacionadas con "users": si se borra el usuario, se borran sus sesiones y códigos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            // En este sistema solo los usuarios inician sesión: el token pertenece a un usuario.
            $table->foreign('tokenable_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('codigos_verificacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('proposito', 30);                 // recuperar_contrasena
            $table->string('codigo');                        // código de 6 dígitos (guardado cifrado)
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->string('token_cambio')->nullable();      // permiso temporal tras verificar el código (cifrado)
            $table->timestamp('expira_en');
            $table->timestamp('verificado_en')->nullable();
            $table->timestamp('usado_en')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'proposito']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('codigos_verificacion');
        Schema::dropIfExists('personal_access_tokens');
    }
};
