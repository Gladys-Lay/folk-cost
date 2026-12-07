<?php

namespace App\Http\Middleware;

use App\Services\RegistroAccesos;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Anota la última actividad del usuario en la bitácora de accesos. */
class RegistrarActividad
{
    public function __construct(private RegistroAccesos $accesos) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->accesos->actividad($request);

        return $next($request);
    }
}
