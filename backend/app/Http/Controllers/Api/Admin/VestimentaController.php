<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\VestimentaRequest;
use App\Models\Material;
use App\Models\Vestimenta;
use App\Services\Cotizador;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VestimentaController extends Controller
{
    public function index(Request $request, Cotizador $cotizador): JsonResponse
    {
        $vestimentas = Vestimenta::with(['danza:id,nombre', 'materiales'])->withCount(['pedidos', 'prendas',
            'prendas as prendas_disponibles_count' => fn ($q) => $q->where('estado', 'disponible')])
            ->when($request->danza_id, fn ($q, $id) => $q->where('danza_id', $id))
            ->when($request->q, fn ($q, $t) => $q->whereRaw('lower(nombre) like ?', ['%'.mb_strtolower($t).'%']))
            ->orderBy('nombre')
            ->get()
            ->map(function (Vestimenta $v) use ($cotizador) {
                // Precio de confección por prenda para un grupo grande, con los materiales de la receta
                $precio = $v->materiales->isNotEmpty() ? $cotizador->confeccion($v, (int) config('folkcost.grupo_grande_desde'))['precio_unitario'] : null;
                $materiales = $v->materiales->count();
                $v->unsetRelation('materiales');

                return $v->toArray() + ['precio_base' => $precio, 'materiales_count' => $materiales];
            });

        return response()->json($vestimentas);
    }

    public function show(Vestimenta $vestimenta): JsonResponse
    {
        $vestimenta->load(['danza', 'materiales', 'fotos']);

        return response()->json($vestimenta->toArray() + [
            'receta' => $vestimenta->materiales->map(fn ($m) => [
                'material_id' => $m->id, 'material' => $m->nombre, 'categoria' => $m->categoria, 'unidad' => $m->unidad,
                'precio_unitario' => $m->precio_unitario, 'componente' => $m->pivot->componente,
                'cantidad' => (int) ceil((float) $m->pivot->cantidad), 'personalizable' => (bool) $m->pivot->personalizable,
            ])->values(),
        ]);
    }

    public function store(VestimentaRequest $request): JsonResponse
    {
        $vestimenta = DB::transaction(function () use ($request) {
            $datos = $request->safe()->except(['receta', 'imagen', 'quitar_imagen', 'precios_materiales']);
            if ($request->hasFile('imagen')) {
                $datos['imagen'] = $request->file('imagen')->store('vestimentas', 'public');
            }
            $vestimenta = Vestimenta::create($datos);
            $this->guardarPrecios($request->validated('precios_materiales') ?? []);
            $this->guardarReceta($vestimenta, $request->validated('receta'));

            return $vestimenta;
        });

        return response()->json($vestimenta, 201);
    }

    /** Se envía con POST + _method=PUT porque lleva archivo (multipart). */
    public function update(VestimentaRequest $request, Vestimenta $vestimenta): JsonResponse
    {
        DB::transaction(function () use ($request, $vestimenta) {
            $datos = $request->safe()->except(['receta', 'imagen', 'quitar_imagen', 'precios_materiales']);

            if ($request->hasFile('imagen') || $request->boolean('quitar_imagen')) {
                if ($vestimenta->imagen) {
                    Storage::disk('public')->delete($vestimenta->imagen);
                }
                $datos['imagen'] = $request->hasFile('imagen') ? $request->file('imagen')->store('vestimentas', 'public') : null;
            }

            $vestimenta->update($datos);
            $this->guardarPrecios($request->validated('precios_materiales') ?? []);
            $this->guardarReceta($vestimenta, $request->validated('receta'));
        });

        return response()->json($vestimenta->fresh());
    }

    public function destroy(Vestimenta $vestimenta): JsonResponse
    {
        abort_if($vestimenta->pedidos()->exists() || $vestimenta->prendas()->exists(), 422, 'No se puede eliminar porque tiene fletes o prendas registradas. Puedes ocultarlo del catálogo.');

        if ($vestimenta->imagen) {
            Storage::disk('public')->delete($vestimenta->imagen);
        }
        foreach ($vestimenta->fotos as $foto) {
            Storage::disk('public')->delete($foto->archivo);
        }
        $vestimenta->delete();

        return response()->json(['message' => 'Vestimenta eliminada.']);
    }

    /** Precios de material corregidos desde la receta (valen para todos los trajes que usan ese material). */
    private function guardarPrecios(array $precios): void
    {
        foreach ($precios as $id => $precio) {
            Material::whereKey((int) $id)->update(['precio_unitario' => round((float) $precio, 2)]);
        }
    }

    private function guardarReceta(Vestimenta $vestimenta, array $receta): void
    {
        $vestimenta->materiales()->detach();
        foreach ($receta as $fila) {
            $vestimenta->materiales()->attach($fila['material_id'], [
                'componente' => trim($fila['componente']),
                'cantidad' => $fila['cantidad'],
                'personalizable' => (bool) ($fila['personalizable'] ?? false),
            ]);
        }
    }

    /** Agrega fotos a la galería del traje (hasta 6 en total). */
    public function subirFotos(Request $request, Vestimenta $vestimenta): JsonResponse
    {
        $request->validate([
            'fotos' => ['required', 'array', 'min:1', 'max:6'],
            'fotos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], ['fotos.*.image' => 'Cada archivo debe ser una imagen.', 'fotos.*.max' => 'Cada foto debe pesar como máximo 3 MB.', 'fotos.*.mimes' => 'Las fotos deben ser JPG, PNG o WEBP.']);

        $actuales = $vestimenta->fotos()->count();
        abort_if($actuales + count($request->file('fotos')) > 6, 422, 'Cada traje puede tener hasta 6 fotos en la galería (ya tiene '.$actuales.').');

        foreach ($request->file('fotos') as $i => $archivo) {
            $vestimenta->fotos()->create(['archivo' => $archivo->store('vestimentas', 'public'), 'orden' => $actuales + $i]);
        }

        return response()->json(['message' => 'Fotos agregadas.', 'fotos' => $vestimenta->fotos()->get()], 201);
    }

    public function borrarFoto(Vestimenta $vestimenta, \App\Models\VestimentaFoto $foto): JsonResponse
    {
        abort_unless($foto->vestimenta_id === $vestimenta->id, 404);
        Storage::disk('public')->delete($foto->archivo);
        $foto->delete();

        return response()->json(['message' => 'Foto eliminada.']);
    }
}
