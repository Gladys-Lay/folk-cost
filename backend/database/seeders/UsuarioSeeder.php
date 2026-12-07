<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UsuarioSeeder extends Seeder
{
    public function run(): void
    {
        // Cuenta principal del taller (correo real: aquí llegan los códigos de verificación)
        User::updateOrCreate(['email' => 'delaymet17@gmail.com'], [
            'name' => 'Administración Folk Cost', 'password' => 'FolkCost2026',
            'rol' => User::ROL_ADMIN, 'telefono' => '70000001', 'email_verified_at' => now(),
        ]);

        User::updateOrCreate(['email' => 'admin@folkcost.test'], [
            'name' => 'Administrador del taller', 'password' => 'Admin12345',
            'rol' => User::ROL_ADMIN, 'telefono' => '70000000', 'email_verified_at' => now(),
        ]);

        User::updateOrCreate(['email' => 'cliente@folkcost.test'], [
            'name' => 'Cliente de prueba', 'password' => 'Cliente12345',
            'rol' => User::ROL_CLIENTE, 'telefono' => '71111111', 'email_verified_at' => now(),
        ]);
    }
}
