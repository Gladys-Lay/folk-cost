<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Diapositiva;
use App\Models\Evento;
use App\Models\Tienda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Datos públicos: tiendas afiliadas, eventos próximos y carrusel de la portada. */
class TiendaPublicaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['danza_id' => ['nullable', 'integer']]);

        return response()->json(Tienda::where('activo', true)
            ->with('danzas:id,nombre')
            ->withCount(['vestimentas' => fn ($q) => $q->where('activo', true)])
            ->when($request->danza_id, fn ($q, $id) => $q->whereHas('danzas', fn ($d) => $d->where('danzas.id', $id)))
            ->orderBy('nombre')
            ->get()
            ->map(fn (Tienda $t) => collect($t->toArray())->except(['comision', 'qr_url', 'titular_qr'])));
    }

    public function show(Tienda $tienda): JsonResponse
    {
        abort_unless($tienda->activo, 404);

        return response()->json(collect($tienda->load('danzas:id,nombre')->toArray())->except(['comision', 'qr_url', 'titular_qr']));
    }

    public function eventos(): JsonResponse
    {
        return response()->json(Evento::proximos()->limit(12)->get());
    }

    public function carrusel(): JsonResponse
    {
        return response()->json(Diapositiva::where('activo', true)->orderBy('orden')->orderBy('id')->get());
    }
}
