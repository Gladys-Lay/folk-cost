<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

class Acceso extends Model
{
    protected $table = 'accesos';

    /** Minutos sin actividad para dar por terminada una visita. */
    public const MINUTOS_INACTIVIDAD = 30;

    public const TIPOS_SALIDA = [
        'cerrar_sesion' => 'Cerró sesión',
        'cierre_pagina' => 'Cerró la página',
        'inactividad' => 'Por inactividad',
        'contrasena_cambiada' => 'Cambió su contraseña',
        'cuenta_desactivada' => 'Cuenta desactivada',
    ];

    protected $fillable = [
        'user_id', 'token_id', 'email', 'resultado', 'metodo', 'navegador', 'user_agent',
        'ingreso_en', 'ultima_actividad_en', 'salida_en', 'tipo_salida',
    ];

    protected function casts(): array
    {
        return ['ingreso_en' => 'datetime', 'ultima_actividad_en' => 'datetime', 'salida_en' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Datos del equipo desde donde se conecta. */
    public static function datosDe(Request $request): array
    {
        $ua = (string) $request->userAgent();

        return [
            'user_agent' => mb_substr($ua, 0, 255),
            'navegador' => self::describirNavegador($ua),
        ];
    }

    public static function describirNavegador(string $ua): string
    {
        $navegador = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            $ua === '' => 'Desconocido',
            default => 'Otro',
        };
        $sistema = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };

        return trim($navegador.($sistema ? " · {$sistema}" : ''));
    }
}
