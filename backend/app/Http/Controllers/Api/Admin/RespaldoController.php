<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Respaldo;
use Illuminate\Http\JsonResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Respaldos desde el panel: crear y descargar. RESTAURAR no se puede desde la web (es peligroso):
 * solo con el comando php artisan folkcost:restaurar en la computadora del servidor.
 */
class RespaldoController extends Controller
{
    public function __construct(private Respaldo $respaldo) {}

    public function index(): JsonResponse
    {
        return response()->json(['respaldos' => $this->respaldo->lista(), 'guardar' => (int) config('folkcost.respaldos_guardar')]);
    }

    public function store(): JsonResponse
    {
        try {
            $r = $this->respaldo->crear();
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }

        return response()->json(['message' => 'Respaldo creado: '.$r['archivo'].'.', 'respaldo' => $r], 201);
    }

    public function descargar(string $archivo): BinaryFileResponse
    {
        try {
            return response()->download($this->respaldo->ruta($archivo), $archivo, ['Cache-Control' => 'private, no-store']);
        } catch (RuntimeException) {
            abort(404);
        }
    }
}
