<?php

namespace App\Http\Controllers\Api\Admin;

use App\Support\Hoy;
use App\Http\Controllers\Controller;
use App\Models\Evento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Eventos folklóricos (Gran Poder, Carnaval de Oruro...): se muestran en la página y se eligen al alquilar. */
class EventoController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Evento::withCount(['pedidos' => fn ($q) => $q->where('estado', '!=', 'cancelado')])
            ->orderByDesc('fecha_inicio')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $evento = Evento::create($this->datos($request));

        return response()->json(['message' => 'Evento registrado.', 'evento' => $evento], 201);
    }

    public function update(Request $request, Evento $evento): JsonResponse
    {
        $evento->update($this->datos($request, $evento));

        return response()->json(['message' => 'Evento actualizado.', 'evento' => $evento->fresh()]);
    }

    public function destroy(Evento $evento): JsonResponse
    {
        if ($evento->pedidos()->exists()) {
            $evento->update(['activo' => false]);

            return response()->json(['message' => 'El evento tiene pedidos: se ocultó en lugar de borrarse.']);
        }
        if ($evento->imagen) {
            Storage::disk('public')->delete($evento->imagen);
        }
        $evento->delete();

        return response()->json(['message' => 'Evento eliminado.']);
    }

    private function datos(Request $request, ?Evento $evento = null): array
    {
        if ($request->has('activo')) {
            $request->merge(['activo' => filter_var($request->input('activo'), FILTER_VALIDATE_BOOLEAN)]);
        }
        if ($request->input('fecha_fin') === '') {
            $request->merge(['fecha_fin' => null]);
        }
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:120'],
            'fecha_inicio' => ['required', 'date', $evento ? 'date' : 'after_or_equal:'.Hoy::fecha()],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'ciudad' => ['required', 'string', 'max:80'],
            'lugar' => ['nullable', 'string', 'max:160'],
            'descripcion' => ['nullable', 'string', 'max:1500'],
            'activo' => ['sometimes', 'boolean'],
            'imagen' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:3072'],
            'quitar_imagen' => ['sometimes'],
        ], [
            'fecha_inicio.after_or_equal' => 'Un evento nuevo debe ser de hoy en adelante.',
            'fecha_fin.after_or_equal' => 'La fecha de fin no puede ser antes del inicio.',
        ], ['fecha_inicio' => 'fecha de inicio', 'fecha_fin' => 'fecha de fin']);

        unset($datos['quitar_imagen']);
        if ($request->hasFile('imagen') || $request->boolean('quitar_imagen')) {
            if ($evento?->imagen) {
                Storage::disk('public')->delete($evento->imagen);
            }
            $datos['imagen'] = $request->hasFile('imagen') ? $request->file('imagen')->store('eventos', 'public') : null;
        } else {
            unset($datos['imagen']);
        }

        return $datos;
    }
}
