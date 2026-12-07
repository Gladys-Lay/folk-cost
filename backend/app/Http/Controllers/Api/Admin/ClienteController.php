<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\BienvenidaUsuario;
use App\Services\Notificador;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class ClienteController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            User::where('rol', User::ROL_CLIENTE)
                ->withCount(['pedidos' => fn ($q) => $q->where('estado', '!=', 'cancelado')])
                ->withSum(['pedidos' => fn ($q) => $q->where('estado', '!=', 'cancelado')], 'monto_total')
                ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w
                    ->whereRaw('lower(name) like ?', ['%'.mb_strtolower($t).'%'])
                    ->orWhere('email', 'like', '%'.mb_strtolower($t).'%')
                    ->orWhere('telefono', 'like', "%{$t}%")))
                ->orderBy('name')
                ->paginate($request->integer('por_pagina', 15))
        );
    }

    public function show(User $cliente): JsonResponse
    {
        abort_unless($cliente->rol === User::ROL_CLIENTE, 404);

        return response()->json([
            'cliente' => $cliente,
            'pedidos' => $cliente->pedidos()->with('vestimenta:id,nombre')->withSum('pagos', 'monto')->latest()->get(),
            'cotizaciones' => \App\Models\Cotizacion::where('user_id', $cliente->id)->with('vestimenta:id,nombre')->latest()->get(),
        ]);
    }

    /** El taller registra a un cliente (por ejemplo, el delegado de una fraternidad que vino al local). */
    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate($this->reglas() + [
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()],
        ], $this->mensajes());

        $cliente = User::create($datos + ['rol' => User::ROL_CLIENTE, 'activo' => true]);
        Notificador::enviar($cliente, new BienvenidaUsuario());

        return response()->json(['message' => "Cliente {$cliente->name} registrado. Le enviamos un correo de bienvenida.", 'cliente' => $cliente], 201);
    }

    /** Editar datos o activar/desactivar la cuenta (se puede mandar solo lo que cambia). */
    public function update(Request $request, User $cliente): JsonResponse
    {
        abort_unless($cliente->rol === User::ROL_CLIENTE, 404);
        $reglas = collect($this->reglas($cliente->id))->map(fn ($r) => ['sometimes', ...$r])->all();
        $datos = $request->validate($reglas + ['activo' => ['sometimes', 'boolean']], $this->mensajes());
        $cliente->update($datos);

        if (array_key_exists('activo', $datos) && ! $cliente->activo) {
            app(\App\Services\RegistroAccesos::class)->cerrarTodas($cliente, 'cuenta_desactivada');
            $cliente->tokens()->delete();
        }

        return response()->json([
            'message' => array_key_exists('activo', $datos) && count($datos) === 1
                ? ($cliente->activo ? 'Cliente activado.' : 'Cliente desactivado: ya no podrá ingresar.')
                : 'Datos del cliente actualizados.',
            'cliente' => $cliente,
        ]);
    }

    private function reglas(?int $id = null): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[\pL\s\.\'-]+$/u'],
            'email' => ['required', 'email:rfc', 'max:150', 'unique:users,email'.($id ? ",{$id}" : '')],
            'telefono' => ['required', 'regex:/^[67]\d{7}$/'],
        ];
    }

    private function mensajes(): array
    {
        return [
            'name.regex' => 'El nombre solo puede tener letras, sin números ni símbolos.',
            'email.unique' => 'Ya existe una cuenta con este correo.',
            'telefono.regex' => 'El celular debe tener 8 dígitos y empezar con 6 o 7.',
        ];
    }
}
