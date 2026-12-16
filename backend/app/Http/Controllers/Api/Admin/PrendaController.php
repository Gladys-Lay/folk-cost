<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Prenda;
use App\Models\Vestimenta;
use App\Services\PedidoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Inventario de trajes para flete: cada prenda física con su talla, salidas y estado. */
class PrendaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'vestimenta_id' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in(Prenda::ESTADOS)],
            'talla' => ['nullable', Rule::in([...Vestimenta::TALLAS_ADULTO, ...Vestimenta::TALLAS_NINO])],
            'salida' => ['nullable', 'integer', 'between:1,3'],
        ]);

        $prendas = Prenda::with(['vestimenta:id,nombre,tipo', 'pedidos' => fn ($q) => $q->whereIn('estado', ['reservado', 'listo', 'entregado'])->select('pedidos.id', 'codigo', 'evento_id', 'otro_evento', 'grupo', 'fecha_devolucion')->with('eventoRelacionado:id,nombre')])
            ->when($request->vestimenta_id, fn ($q, $v) => $q->where('vestimenta_id', $v))
            ->when($request->estado, fn ($q, $e) => $q->where('estado', $e))
            ->when($request->talla, fn ($q, $t) => $q->where('talla', $t))
            ->when($request->salida, fn ($q, $s) => $s >= 3 ? $q->where('salidas', '>=', 2) : $q->where('salidas', $s - 1))
            ->orderBy('codigo')
            ->paginate($request->integer('por_pagina', 25));

        $resumen = Prenda::selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado');

        return response()->json($prendas->toArray() + ['resumen' => $resumen]);
    }

    /** Agrega N prendas de un modelo (por ejemplo, trajes comprados o confeccionados para el stock). */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'vestimenta_id' => ['required', 'integer', Rule::exists('vestimentas', 'id')],
            'tallas' => ['required', 'array'],
            'tallas.*' => ['integer', 'min:0', 'max:200'],
            'salidas' => ['required', 'integer', 'min:0', 'max:50'],
        ], [], ['salidas' => 'salidas anteriores']);

        $vestimenta = Vestimenta::with('danza')->findOrFail($datos['vestimenta_id']);
        // Solo las tallas de la categoría del traje (adultos S–XL, niños 4–14)
        $tallas = array_filter(array_intersect_key($datos['tallas'], array_flip(Vestimenta::tallasDe($vestimenta->tipo))));
        abort_if(! $tallas, 422, 'Indica cuántas prendas agregar en al menos una talla de '.($vestimenta->tipo === 'Niño' ? 'niño (4 a 14)' : 'adulto (S a XL)').'.');
        $total = DB::transaction(function () use ($vestimenta, $tallas, $datos) {
            $n = 0;
            foreach ($tallas as $talla => $cantidad) {
                for ($i = 0; $i < $cantidad; $i++, $n++) {
                    Prenda::create(['vestimenta_id' => $vestimenta->id, 'codigo' => PedidoService::siguienteCodigo($vestimenta),
                        'talla' => $talla, 'salidas' => $datos['salidas'], 'estado' => 'disponible']);
                }
            }

            return $n;
        });

        return response()->json(['message' => "Se agregaron {$total} prenda(s) de {$vestimenta->nombre}."], 201);
    }

    /** Mantenimiento, baja o volver a disponible (las reservadas o fletadas solo cambian con su flete). */
    public function update(Request $request, Prenda $prenda): JsonResponse
    {
        $prenda->loadMissing('vestimenta');
        $tallas = $prenda->vestimenta?->tipo === 'Niño' ? ['4', '6', '8', '10', '12', '14'] : ['S', 'M', 'L', 'XL'];
        $datos = $request->validate([
            'estado' => ['required', Rule::in(['disponible', 'mantenimiento', 'baja'])],
            'talla' => ['sometimes', 'required', Rule::in($tallas)],
            'salidas' => ['sometimes', 'required', 'integer', 'min:0', 'max:50'],
            'notas' => ['nullable', 'string', 'max:255'],
        ], ['talla.in' => 'Elige una talla de '.implode(', ', $tallas).'.'], ['salidas' => 'cantidad de salidas']);
        abort_if(in_array($prenda->estado, ['reservada', 'alquilada'], true), 422, 'Esta prenda está en un alquiler. Cambia el estado del alquiler, no de la prenda.');

        $prenda->update($datos);

        return response()->json(['message' => "Prenda {$prenda->codigo}: ".Prenda::NOMBRES_ESTADO[$datos['estado']].'.']);
    }
}
