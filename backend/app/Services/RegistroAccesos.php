<?php

namespace App\Services;

use App\Models\Acceso;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Lleva la bitácora de accesos:
 *  - ingreso:  al iniciar sesión (o al volver con la sesión recordada).
 *  - actividad: el navegador avisa cada minuto que la página sigue abierta ("latido").
 *  - salida:   al cerrar sesión, al cerrar la página, por inactividad (30 min) o al cambiar la contraseña.
 */
class RegistroAccesos
{
    /** Si la página se cerró y se vuelve a abrir antes de este tiempo (ej. al recargar), es la misma visita. */
    private const SEGUNDOS_REANUDAR = 120;

    public function ingreso(User $usuario, Request $request, PersonalAccessToken $token, string $metodo = 'contrasena'): Acceso
    {
        return Acceso::create(Acceso::datosDe($request) + [
            'user_id' => $usuario->id,
            'token_id' => $token->id,
            'email' => $usuario->email,
            'resultado' => 'exitoso',
            'metodo' => $metodo,
            'ingreso_en' => now(),
            'ultima_actividad_en' => now(),
        ]);
    }

    public function intentoFallido(string $email, ?User $usuario, Request $request, string $resultado = 'fallido'): void
    {
        Acceso::create(Acceso::datosDe($request) + [
            'user_id' => $usuario?->id,
            'email' => mb_substr(mb_strtolower($email), 0, 150),
            'resultado' => $resultado,
            'ingreso_en' => now(),
            'salida_en' => now(),
        ]);
    }

    /** Se llama en cada petición con sesión: mantiene viva la visita o abre una nueva. */
    public function actividad(Request $request): void
    {
        $usuario = $request->user();
        $token = $usuario?->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            return; // pruebas automáticas o tokens temporales
        }

        $acceso = Acceso::where('token_id', $token->id)->where('resultado', 'exitoso')->latest('id')->first();
        $limite = now()->subMinutes(Acceso::MINUTOS_INACTIVIDAD);

        if ($acceso && $acceso->salida_en === null && $acceso->ultima_actividad_en && $acceso->ultima_actividad_en->lt($limite)) {
            // Pasó demasiado tiempo sin actividad: esa visita terminó cuando dejó de moverse
            $acceso->update(['salida_en' => $acceso->ultima_actividad_en->max($acceso->ingreso_en), 'tipo_salida' => 'inactividad']);
            $acceso = null;
        }

        if ($acceso && $acceso->salida_en !== null) {
            if ($acceso->tipo_salida === 'cierre_pagina' && $acceso->salida_en->gt(now()->subSeconds(self::SEGUNDOS_REANUDAR))) {
                $acceso->update(['salida_en' => null, 'tipo_salida' => null, 'ultima_actividad_en' => now()]);

                return; // solo recargó la página
            }
            $acceso = null;
        }

        if (! $acceso) {
            $this->ingreso($usuario, $request, $token, 'sesion_recordada');

            return;
        }

        if (! $acceso->ultima_actividad_en || $acceso->ultima_actividad_en->lt(now()->subSeconds(50))) {
            $acceso->update(['ultima_actividad_en' => now()]);
        }
    }

    public function salida(int $tokenId, string $tipo): void
    {
        Acceso::where('token_id', $tokenId)->whereNull('salida_en')->where('resultado', 'exitoso')
            ->update(['salida_en' => now(), 'ultima_actividad_en' => now(), 'tipo_salida' => $tipo, 'updated_at' => now()]);
    }

    /** Cierra todas las visitas abiertas del usuario (salvo la del token indicado). */
    public function cerrarTodas(User $usuario, string $tipo, ?int $exceptoToken = null): void
    {
        Acceso::where('user_id', $usuario->id)->whereNull('salida_en')->where('resultado', 'exitoso')
            ->when($exceptoToken, fn ($q) => $q->where(fn ($w) => $w->whereNull('token_id')->orWhere('token_id', '!=', $exceptoToken)))
            ->update(['salida_en' => now(), 'tipo_salida' => $tipo, 'updated_at' => now()]);
    }
}
