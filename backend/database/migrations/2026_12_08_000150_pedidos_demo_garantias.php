<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Antes esta migración cargaba 4 alquileres de ejemplo con garantías.
 * Las migraciones solo deben crear la estructura de la base de datos, así que esos datos de ejemplo
 * pasaron a database/seeders/GarantiasDemoSeeder.php (se cargan con: php artisan db:seed).
 * El archivo se conserva vacío porque las bases ya instaladas lo tienen registrado como ejecutado.
 */
return new class extends Migration
{
    public function up(): void {}

    public function down(): void {}
};
