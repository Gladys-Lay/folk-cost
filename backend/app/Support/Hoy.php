<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * «Hoy» según la hora de Bolivia (config folkcost.zona_horaria), no la del servidor (UTC).
 * Entre las 20:00 y las 24:00 de La Paz, en UTC ya es el día siguiente: sin esto, un pago hecho
 * el 16 a las 23:00 quedaba con fecha 17, y los atrasos se contaban un día antes.
 */
final class Hoy
{
    /** Fecha de hoy en La Paz, como texto «2026-12-16». */
    public static function fecha(): string
    {
        return now(config('folkcost.zona_horaria'))->toDateString();
    }

    /** Inicio del día de hoy en La Paz, para comparar con las columnas de tipo fecha (date). */
    public static function inicio(): Carbon
    {
        return Carbon::parse(self::fecha());
    }
}
