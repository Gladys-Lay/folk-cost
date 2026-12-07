<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cuando el backend se publica con un túnel (Cloudflare o ngrok), desde afuera solo se puede abrir
 * la página del QR de pago (/pago/...) y su botón de pagar. El resto de la API sigue disponible únicamente en localhost.
 */
class SoloPagoEnTunel
{
    private const DOMINIOS_TUNEL = ['.trycloudflare.com', '.ngrok-free.app', '.ngrok-free.dev', '.ngrok.app', '.ngrok.io'];

    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        foreach (self::DOMINIOS_TUNEL as $dominio) {
            if (str_ends_with($host, $dominio)) {
                $permitido = $request->is('pago/*') && ($request->isMethod('GET') || ($request->isMethod('POST') && $request->is('pago/*/pagar')));
                abort_unless($permitido, 404);
                break;
            }
        }

        return $next($request);
    }
}
