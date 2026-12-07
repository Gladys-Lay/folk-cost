<?php

namespace App\Services;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envía correos sin romper la operación si el correo falla (por ejemplo, si el SMTP no está
 * configurado). El error queda registrado en storage/logs/laravel.log.
 */
class Notificador
{
    public static function enviar(mixed $destinatarios, Notification $notificacion): void
    {
        $lista = is_iterable($destinatarios) ? $destinatarios : [$destinatarios];

        foreach ($lista as $destino) {
            try {
                $destino->notify($notificacion);
            } catch (Throwable $e) {
                Log::error('No se pudo enviar '.class_basename($notificacion).' a '.($destino->email ?? '?').': '.$e->getMessage());
            }
        }
    }

    public static function url(string $ruta = ''): string
    {
        return rtrim(config('folkcost.frontend_url'), '/').'/'.ltrim($ruta, '/');
    }
}
