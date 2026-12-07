<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cotizacion;
use App\Services\CotizacionService;
use App\Services\Cotizador;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Cotizaciones de confección: revisar el cálculo, ajustar y enviar al cliente. */
class CotizacionController extends Controller
{
    public function __construct(private CotizacionService $servicio, private Cotizador $cotizador) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'estado' => ['nullable', Rule::in(Cotizacion::ESTADOS)],
            'grupo' => ['nullable', Rule::in(['grande', 'pequeno'])],
            'q' => ['nullable', 'string', 'max:80'],
        ]);
        $this->servicio->marcarVencidas();

        $lista = Cotizacion::with(['cliente:id,name,email,telefono', 'vestimenta:id,nombre', 'pedido:id,cotizacion_id,codigo,estado'])
            ->when($request->estado, fn ($q, $e) => $q->where('estado', $e))
            ->when($request->grupo, fn ($q, $g) => $q->where('grupo', $g))
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w
                ->whereRaw('lower(nombre_grupo) like ?', ['%'.mb_strtolower($t).'%'])
                ->orWhereHas('cliente', fn ($c) => $c->whereRaw('lower(name) like ?', ['%'.mb_strtolower($t).'%']))))
            ->orderByRaw("CASE estado WHEN 'solicitada' THEN 0 WHEN 'enviada' THEN 1 ELSE 2 END")
            ->latest()->paginate($request->integer('por_pagina', 15));

        $conteo = Cotizacion::selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado');

        return response()->json($lista->toArray() + ['por_estado' => $conteo]);
    }

    public function show(Cotizacion $cotizacion): JsonResponse
    {
        $this->servicio->marcarVencidas();

        return response()->json($cotizacion->refresh()->load(['cliente:id,name,email,telefono', 'vestimenta.danza', 'pedido:id,cotizacion_id,codigo,estado']));
    }

    /** Vista previa del precio con un ajuste (no guarda nada). */
    public function calcular(Request $request, Cotizacion $cotizacion): JsonResponse
    {
        $datos = $request->validate(['ajuste' => ['nullable', 'numeric', 'between:-100000,100000']]);

        return response()->json($this->cotizador->confeccion($cotizacion->vestimenta, $cotizacion->cantidad, $cotizacion->elecciones ?? [], (float) ($datos['ajuste'] ?? 0)));
    }

    public function enviar(Request $request, Cotizacion $cotizacion): JsonResponse
    {
        $datos = $request->validate([
            'ajuste' => ['nullable', 'numeric', 'between:-100000,100000'],
            'mensaje_taller' => ['nullable', 'string', 'max:1500'],
            'fecha_requerida' => ['nullable', 'date', 'after:today'],
        ], [], ['ajuste' => 'ajuste por prenda', 'mensaje_taller' => 'mensaje']);

        $cot = $this->servicio->enviar($cotizacion, $datos);

        return response()->json(['message' => "Cotización {$cot->codigo} enviada a {$cot->cliente->name} por correo.", 'cotizacion' => $cot]);
    }

    /** POST /admin/cotizaciones/{c}/cita {estado} — el taller marca si el cliente vino a su cita. */
    public function estadoCita(Request $request, Cotizacion $cotizacion): JsonResponse
    {
        abort_unless($cotizacion->cita_en, 422, 'Esta cotización no tiene cita agendada.');
        $datos = $request->validate(['estado' => ['required', \Illuminate\Validation\Rule::in(array_keys(Cotizacion::ESTADOS_CITA))]]);
        $cotizacion->update(['cita_estado' => $datos['estado']]);

        return response()->json(['message' => 'Cita marcada como «'.Cotizacion::ESTADOS_CITA[$datos['estado']].'».',
            'cotizacion' => $cotizacion->refresh()->load(['cliente:id,name,email,telefono', 'vestimenta.danza', 'pedido:id,cotizacion_id,codigo,estado'])]);
    }
}
