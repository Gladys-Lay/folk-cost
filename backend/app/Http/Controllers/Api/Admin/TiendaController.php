<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tienda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Tiendas afiliadas: las registra el administrador (datos, danzas, foto, QR de pago y comisión). */
class TiendaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tiendas = Tienda::with('danzas:id,nombre')
            ->withCount(['vestimentas', 'pedidos as alquileres_count' => fn ($q) => $q->where('estado', '!=', 'cancelado')])
            ->withSum(['pedidos as monto_alquileres' => fn ($q) => $q->where('estado', '!=', 'cancelado')], 'monto_total')
            ->withSum(['pedidos as comision_total' => fn ($q) => $q->where('estado', '!=', 'cancelado')], 'comision')
            ->when($request->q, fn ($q, $t) => $q->whereRaw('lower(nombre) like ?', ['%'.mb_strtolower($t).'%']))
            ->when($request->danza_id, fn ($q, $id) => $q->whereHas('danzas', fn ($d) => $d->where('danzas.id', $id)))
            ->orderByDesc('activo')->orderBy('nombre')->get();

        return response()->json($tiendas);
    }

    public function show(Tienda $tienda): JsonResponse
    {
        return response()->json($tienda->load(['danzas:id,nombre', 'vestimentas:id,tienda_id,nombre,tipo,activo,precio_salida_1'])->toArray());
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $this->validar($request);
        $tienda = DB::transaction(function () use ($request, $datos) {
            $tienda = Tienda::create($this->conArchivos($request, $datos));
            $tienda->danzas()->sync($datos['danzas'] ?? []);

            return $tienda;
        });

        return response()->json(['message' => 'Tienda registrada.', 'tienda' => $tienda->load('danzas:id,nombre')], 201);
    }

    public function update(Request $request, Tienda $tienda): JsonResponse
    {
        $datos = $this->validar($request, $tienda);
        DB::transaction(function () use ($request, $datos, $tienda) {
            $tienda->update($this->conArchivos($request, $datos, $tienda));
            $tienda->danzas()->sync($datos['danzas'] ?? []);
        });

        return response()->json(['message' => 'Tienda actualizada.', 'tienda' => $tienda->fresh()->load('danzas:id,nombre')]);
    }

    /** Si ya tiene alquileres no se borra (se guarda el historial): se desactiva. */
    public function destroy(Tienda $tienda): JsonResponse
    {
        if ($tienda->pedidos()->exists()) {
            $tienda->update(['activo' => false]);

            return response()->json(['message' => 'La tienda tiene alquileres registrados: se desactivó en lugar de borrarse.']);
        }
        $tienda->vestimentas()->update(['tienda_id' => null]);
        Storage::disk('public')->delete(array_filter([$tienda->foto, $tienda->qr_pago]));
        $tienda->delete();

        return response()->json(['message' => 'Tienda eliminada.']);
    }

    private function validar(Request $request, ?Tienda $tienda = null): array
    {
        // multipart: las danzas llegan como texto JSON y los booleanos como "1"/"0"
        if (is_string($request->input('danzas'))) {
            $request->merge(['danzas' => json_decode($request->input('danzas'), true) ?? 'invalido']);
        }
        if ($request->has('activo')) {
            $request->merge(['activo' => filter_var($request->input('activo'), FILTER_VALIDATE_BOOLEAN)]);
        }

        return $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:120', Rule::unique('tiendas', 'nombre')->ignore($tienda?->id)],
            'giro' => ['required', 'string', 'max:120'],
            'descripcion' => ['nullable', 'string', 'max:1500'],
            'direccion' => ['required', 'string', 'min:5', 'max:200'],
            'ciudad' => ['required', 'string', 'max:80'],
            'telefono' => ['required', 'regex:/^[67]\d{7}$/'],
            'telefono_fijo' => ['nullable', 'regex:/^[0-9 ]{7,20}$/'],
            'correo' => ['nullable', 'email:rfc', 'max:150'],
            'mapa_url' => ['nullable', 'url', 'max:500'],
            'horario' => ['nullable', 'string', 'max:120'],
            'titular_qr' => ['nullable', 'string', 'max:120'],
            'comision' => ['required', 'numeric', 'min:0', 'max:0.5'],
            'activo' => ['sometimes', 'boolean'],
            'danzas' => ['nullable', 'array'],
            'danzas.*' => ['integer', 'distinct', 'exists:danzas,id'],
            'foto' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:3072'],
            'qr_pago' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048', 'dimensions:min_width=150,min_height=150'],
            'quitar_foto' => ['sometimes'],
            'quitar_qr' => ['sometimes'],
        ], [
            'telefono.regex' => 'El celular debe tener 8 dígitos y empezar con 6 o 7.',
            'telefono_fijo.regex' => 'El teléfono fijo solo puede tener números y espacios.',
            'comision.max' => 'La comisión no puede pasar del 50 %.',
            'qr_pago.dimensions' => 'La imagen del QR debe medir al menos 150 × 150 píxeles.',
            'nombre.unique' => 'Ya hay una tienda registrada con ese nombre.',
        ], ['comision' => 'comisión', 'qr_pago' => 'QR de pago', 'mapa_url' => 'enlace del mapa', 'telefono' => 'celular']);
    }

    private function conArchivos(Request $request, array $datos, ?Tienda $tienda = null): array
    {
        foreach (['foto' => 'quitar_foto', 'qr_pago' => 'quitar_qr'] as $campo => $quitar) {
            unset($datos[$quitar]);
            if ($request->hasFile($campo) || $request->boolean($quitar)) {
                if ($tienda?->$campo) {
                    Storage::disk('public')->delete($tienda->$campo);
                }
                $datos[$campo] = $request->hasFile($campo) ? $request->file($campo)->store($campo === 'foto' ? 'tiendas' : 'qr', 'public') : null;
            } else {
                unset($datos[$campo]);
            }
        }
        unset($datos['danzas']);

        return $datos;
    }
}
