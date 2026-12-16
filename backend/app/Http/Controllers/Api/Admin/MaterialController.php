<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\MaterialRequest;
use App\Http\Requests\MovimientoRequest;
use App\Models\Material;
use App\Models\MovimientoInventario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MaterialController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            Material::withCount(Material::conteoTrajes())
                ->when($request->categoria, fn ($q, $c) => $q->where('categoria', $c))
                ->when($request->q, fn ($q, $t) => $q->whereRaw('lower(nombre) like ?', ['%'.mb_strtolower($t).'%']))
                ->when($request->boolean('stock_bajo'), fn ($q) => $q->whereColumn('stock', '<=', 'stock_minimo'))
                ->when($request->filled('activo'), fn ($q) => $q->where('activo', $request->boolean('activo')))
                ->orderBy('categoria')->orderBy('nombre')
                ->get()
        );
    }

    public function store(MaterialRequest $request): JsonResponse
    {
        $material = DB::transaction(function () use ($request) {
            $material = Material::create($request->validated());
            if ($material->stock > 0) {
                MovimientoInventario::create([
                    'material_id' => $material->id, 'user_id' => $request->user()->id, 'tipo' => 'entrada',
                    'cantidad' => $material->stock, 'stock_resultante' => $material->stock, 'motivo' => 'Stock inicial',
                ]);
            }

            return $material;
        });

        return response()->json($material, 201);
    }

    public function show(Material $material): JsonResponse
    {
        return response()->json([
            'material' => $material->loadCount(Material::conteoTrajes()),
            'vestimentas' => $material->vestimentas()->orderBy('vestimentas.nombre')->get(['vestimentas.id', 'vestimentas.nombre'])->unique('id')->values(),
            'trajes_afectados' => $material->trajesAfectados(),
            'movimientos' => $material->movimientos()->with(['usuario:id,name', 'pedido:id,codigo'])->latest()->latest('id')->limit(200)->get(),
        ]);
    }

    /**
     * Edita el material. Si viene «stock_contado» (¿Cuánto queda?), en la MISMA transacción se registra
     * un ajuste en el kardex: o se guarda todo o no se guarda nada.
     */
    public function update(MaterialRequest $request, Material $material): JsonResponse
    {
        $datos = $request->validated();
        DB::transaction(function () use ($datos, $material, $request) {
            $material->update(collect($datos)->except(['stock_contado', 'motivo_ajuste'])->all());
            if (array_key_exists('stock_contado', $datos) && $datos['stock_contado'] !== null) {
                $material->moverStock('ajuste', (float) $datos['stock_contado'], $request->user(),
                    trim((string) ($datos['motivo_ajuste'] ?? '')) ?: 'Conteo físico (desde Editar material)');
            }
        });

        return response()->json($material->fresh()->loadCount(Material::conteoTrajes()));
    }

    public function destroy(Material $material): JsonResponse
    {
        $enUso = $material->vestimentas()->exists() || DB::table('pedido_detalles')->where('material_id', $material->id)->exists();
        abort_if($enUso, 422, 'No se puede eliminar porque lo usan vestimentas o pedidos. Puedes desactivarlo.');
        $material->delete();

        return response()->json(['message' => 'Material eliminado.']);
    }

    /** Entrada (compra), salida (merma, uso) o ajuste (conteo físico). */
    public function movimiento(MovimientoRequest $request, Material $material): JsonResponse
    {
        $datos = $request->validated();

        $movimiento = DB::transaction(fn () => $material->moverStock($datos['tipo'], (float) $datos['cantidad'], $request->user(), $datos['motivo']));

        return response()->json(['message' => 'Movimiento registrado.', 'movimiento' => $movimiento, 'material' => $material->fresh()], 201);
    }

    /** Cambia solo el precio del material (desde la receta de un traje). Afecta a todos los trajes que lo usan. */
    public function precio(Request $request, Material $material): Material
    {
        $datos = $request->validate(
            ['precio_unitario' => ['required', 'numeric', 'gt:0', 'max:100000']],
            ['precio_unitario.gt' => 'El precio debe ser mayor a 0.']
        );
        $material->update($datos);

        return $material->loadCount(Material::conteoTrajes());
    }
}
