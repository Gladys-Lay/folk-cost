<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Services\Recibos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Recibos imprimibles, verificación pública por QR y foto del comprobante de pago. */
class ReciboController extends Controller
{
    /** GET /api/mis-pedidos/{pedido}/recibo */
    public function cliente(Request $request, Pedido $pedido): JsonResponse
    {
        abort_unless($pedido->user_id === $request->user()->id, 404);
        abort_unless($pedido->pagos()->exists(), 404, 'Tu recibo aparece cuando pagas el adelanto.');

        return response()->json(Recibos::recibo($pedido));
    }

    /** GET /api/admin/pedidos/{pedido}/recibo */
    public function admin(Pedido $pedido): JsonResponse
    {
        return response()->json(Recibos::recibo($pedido));
    }

    /** GET /api/recibos/verificar/{codigo}?f=firma — público: lo abre quien escanea el QR del recibo. */
    public function verificar(Request $request, string $codigo): JsonResponse
    {
        $datos = Recibos::verificar($codigo, (string) $request->query('f'));

        return $datos ? response()->json($datos) : response()->json(['valido' => false, 'message' => 'Este recibo no es válido o fue alterado.'], 404);
    }

    /** GET /api/comprobantes/{pedido} — la foto del pago solo la ven el dueño del pedido y el taller. */
    public function comprobante(Request $request, Pedido $pedido): StreamedResponse
    {
        $u = $request->user();
        abort_unless($u->rol === 'admin' || $pedido->user_id === $u->id, 404);
        abort_unless($pedido->comprobante && Storage::disk('local')->exists($pedido->comprobante), 404);

        return Storage::disk('local')->response($pedido->comprobante, 'comprobante-'.$pedido->codigo.'.'.pathinfo($pedido->comprobante, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
