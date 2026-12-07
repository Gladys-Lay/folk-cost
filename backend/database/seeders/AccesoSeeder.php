<?php

namespace Database\Seeders;

use App\Models\Acceso;
use App\Models\CambioContrasena;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Accesos de ejemplo de los últimos 30 días (horario de Bolivia) para el reporte de accesos. */
class AccesoSeeder extends Seeder
{
    public function run(): void
    {
        if (Acceso::exists()) {
            return;
        }

        mt_srand(77);
        $usuarios = User::all();
        $navegadores = [
            ['Chrome · Windows', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'],
            ['Chrome · Android', 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36'],
            ['Edge · Windows', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36 Edg/131.0'],
            ['Safari · iOS', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 Version/17.5 Mobile/15E148 Safari/604.1'],
        ];
        $salidas = ['cerrar_sesion', 'cerrar_sesion', 'cierre_pagina', 'cierre_pagina', 'cierre_pagina', 'inactividad'];
        // Las horas con más visitas: mañana, mediodía y noche
        $horas = [8, 9, 9, 10, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 20, 21, 21, 22];

        for ($dia = 30; $dia >= 0; $dia--) {
            $visitas = mt_rand(3, 9);
            for ($i = 0; $i < $visitas; $i++) {
                $u = $usuarios[mt_rand(0, $usuarios->count() - 1)];
                [$nav, $ua] = $navegadores[mt_rand(0, 3)];
                $ingreso = Carbon::now('America/La_Paz')->subDays($dia)->setTime($horas[mt_rand(0, count($horas) - 1)], mt_rand(0, 59), mt_rand(0, 59))->utc();
                if ($ingreso->isFuture()) {
                    continue;
                }

                // A veces primero se equivocan de contraseña
                if (mt_rand(1, 8) === 1) {
                    Acceso::create(['user_id' => $u->id, 'email' => $u->email, 'resultado' => 'fallido', 'navegador' => $nav, 'user_agent' => $ua,
                        'ingreso_en' => $ingreso->copy()->subMinute(), 'salida_en' => $ingreso->copy()->subMinute()]);
                }

                $minutos = $u->rol === 'admin' ? mt_rand(10, 120) : mt_rand(2, 35);
                $salida = $ingreso->copy()->addMinutes($minutos)->addSeconds(mt_rand(0, 59));
                $tipo = $salidas[mt_rand(0, count($salidas) - 1)];
                $abierta = $dia === 0 && $salida->isFuture();

                Acceso::create([
                    'user_id' => $u->id, 'email' => $u->email, 'resultado' => 'exitoso',
                    'metodo' => mt_rand(0, 3) ? 'contrasena' : 'sesion_recordada',
                    'navegador' => $nav, 'user_agent' => $ua,
                    'ingreso_en' => $ingreso,
                    'ultima_actividad_en' => $abierta ? now() : ($tipo === 'inactividad' ? $salida : $salida),
                    'salida_en' => $abierta ? null : $salida,
                    'tipo_salida' => $abierta ? null : $tipo,
                ]);
            }
        }

        // Correos que no existen (alguien probando)
        foreach (['admin@gmail.com', 'test@test.com'] as $i => $correo) {
            $t = Carbon::now()->subDays(3 + $i * 5)->setTime(3, 12 + $i);
            Acceso::create(['email' => $correo, 'resultado' => 'fallido', 'navegador' => 'Otro', 'user_agent' => 'curl/8.0',
                'ingreso_en' => $t, 'salida_en' => $t]);
        }

        // Algunos cambiaron su contraseña (desde Mi cuenta o recuperándola por correo) y volvieron a entrar
        foreach ($usuarios->where('rol', 'cliente')->take(5)->values() as $i => $u) {
            [$nav, $ua] = $navegadores[$i % 4];
            $cambio = Carbon::now('America/La_Paz')->subDays(2 + $i * 5)->setTime(mt_rand(9, 21), mt_rand(0, 59))->utc();
            CambioContrasena::create(['user_id' => $u->id, 'metodo' => $i % 2 ? 'perfil' : 'recuperacion',
                'navegador' => $nav, 'cambiado_en' => $cambio, 'created_at' => $cambio, 'updated_at' => $cambio]);
            $entra = $cambio->copy()->addMinutes(mt_rand(2, 40));
            Acceso::create(['user_id' => $u->id, 'email' => $u->email, 'resultado' => 'exitoso', 'metodo' => 'contrasena',
                'navegador' => $nav, 'user_agent' => $ua, 'ingreso_en' => $entra, 'ultima_actividad_en' => $entra->copy()->addMinutes(12),
                'salida_en' => $entra->copy()->addMinutes(12), 'tipo_salida' => 'cerrar_sesion']);
        }
    }
}
