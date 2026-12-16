<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** php artisan migrate:fresh --seed  → borra todo y vuelve a cargar estos datos. */
    public function run(): void
    {
        $this->call([UsuarioSeeder::class, CatalogoSeeder::class, NegocioSeeder::class, DemoSeeder::class, GarantiasDemoSeeder::class, AccesoSeeder::class]);
    }
}
