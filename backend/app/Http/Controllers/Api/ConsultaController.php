<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Consulta;
use App\Models\User;
use App\Notifications\ConsultaRecibida;
use App\Services\Notificador;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Formulario de Contacto (público) y bandeja de consultas del taller. */
class ConsultaController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[\pL\s\.\'-]+$/u'],
            'email' => ['required', 'email:rfc', 'max:150'],
            'telefono' => ['nullable', 'regex:/^[67]\d{7}$/'],
            'asunto' => ['required', Rule::in(array_keys(Consulta::ASUNTOS))],
            'mensaje' => ['required', 'string', 'min:10', 'max:2000'],
        ], [
            'nombre.regex' => 'El nombre solo puede tener letras.',
            'telefono.regex' => 'El celular debe tener 8 dígitos y empezar con 6 o 7.',
            'mensaje.min' => 'Cuéntanos un poco más (al menos 10 caracteres).',
        ]);

        $consulta = Consulta::create($datos + ['user_id' => $request->user('sanctum')?->id]);
        Notificador::enviar(User::where('rol', User::ROL_ADMIN)->where('activo', true)->get(), new ConsultaRecibida($consulta));

        return response()->json(['message' => '¡Gracias! Recibimos tu consulta y te responderemos pronto.'], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['estado' => ['nullable', Rule::in(['nueva', 'atendida'])]]);

        return response()->json(
            Consulta::when($request->estado, fn ($q, $e) => $q->where('estado', $e))->latest()->paginate(20)->toArray()
            + ['nuevas' => Consulta::where('estado', 'nueva')->count()]
        );
    }

    public function atender(Request $request, Consulta $consulta): JsonResponse
    {
        $datos = $request->validate(['respuesta' => ['nullable', 'string', 'max:2000']]);
        $consulta->update(['estado' => 'atendida', 'respuesta' => $datos['respuesta'] ?? null, 'atendida_en' => now()]);

        return response()->json(['message' => 'Consulta marcada como atendida.']);
    }
}
