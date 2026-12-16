<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Diapositiva;
use App\Models\Evento;
use Illuminate\Http\JsonResponse;

/** Datos públicos de la portada: eventos próximos y carrusel. */
class PortadaController extends Controller
{
    public function eventos(): JsonResponse
    {
        return response()->json(Evento::proximos()->limit(12)->get());
    }

    public function carrusel(): JsonResponse
    {
        return response()->json(Diapositiva::where('activo', true)->orderBy('orden')->orderBy('id')->get());
    }
}
