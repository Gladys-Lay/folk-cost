<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Diapositiva;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Apartado de fotos del carrusel de la página principal. */
class CarruselController extends Controller
{
    public const MAXIMO = 8;

    public function index(): JsonResponse
    {
        return response()->json(Diapositiva::orderBy('orden')->orderBy('id')->get());
    }

    public function store(Request $request): JsonResponse
    {
        abort_if(Diapositiva::count() >= self::MAXIMO, 422, 'El carrusel admite hasta '.self::MAXIMO.' imágenes. Quita alguna antes de agregar otra.');
        $datos = $this->datos($request, true);
        $datos['imagen'] = $request->file('imagen')->store('carrusel', 'public');
        $datos['orden'] ??= (int) Diapositiva::max('orden') + 1;
        $datos['actualizado_por'] = $request->user()->id;

        return response()->json(['message' => 'Imagen agregada al carrusel.', 'diapositiva' => Diapositiva::create($datos)], 201);
    }

    public function update(Request $request, Diapositiva $diapositiva): JsonResponse
    {
        $datos = $this->datos($request, false);
        if ($request->hasFile('imagen')) {
            Storage::disk('public')->delete($diapositiva->imagen);
            $datos['imagen'] = $request->file('imagen')->store('carrusel', 'public');
        } else {
            unset($datos['imagen']);
        }
        $diapositiva->update($datos + ['actualizado_por' => $request->user()->id]);

        return response()->json(['message' => 'Carrusel actualizado.', 'diapositiva' => $diapositiva->fresh()]);
    }

    public function destroy(Diapositiva $diapositiva): JsonResponse
    {
        Storage::disk('public')->delete($diapositiva->imagen);
        $diapositiva->delete();

        return response()->json(['message' => 'Imagen quitada del carrusel.']);
    }

    private function datos(Request $request, bool $nueva): array
    {
        if ($request->has('activo')) {
            $request->merge(['activo' => filter_var($request->input('activo'), FILTER_VALIDATE_BOOLEAN)]);
        }

        return $request->validate([
            'imagen' => [$nueva ? 'required' : 'nullable', 'image', 'mimes:jpeg,png,webp', 'max:4096', 'dimensions:min_width=800,min_height=300'],
            'titulo' => ['required', 'string', 'min:3', 'max:100'],
            'subtitulo' => ['nullable', 'string', 'max:200'],
            'boton' => ['nullable', 'string', 'max:40', 'required_with:enlace'],
            // Solo enlaces internos (empiezan con /): no se puede mandar a los visitantes a otra página
            'enlace' => ['nullable', 'string', 'max:200', 'regex:/^\/[A-Za-z0-9\/_\-?=&%.ñÑ]*$/'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:50'],
            'activo' => ['sometimes', 'boolean'],
        ], [
            'imagen.dimensions' => 'La imagen debe medir al menos 800 × 300 píxeles (horizontal).',
            'imagen.max' => 'La imagen no debe pesar más de 4 MB.',
            'enlace.regex' => 'El enlace debe ser una página del sistema que empiece con / (ej. /catalogo).',
            'boton.required_with' => 'Escribe el texto del botón.',
        ], ['titulo' => 'título', 'subtitulo' => 'subtítulo', 'boton' => 'texto del botón']);
    }
}
