<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Adelantos pagados por QR: registro de SOLO LECTURA (no hay rutas para editar ni borrar desde aquí).
 * Muestra quién pagó, cuándo, cuánto y la referencia del banco, y los comprobantes que esperan revisión.
 */
class AdelantoQrController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'q' => ['nullable', 'string', 'max:80'],
            'tipo' => ['nullable', 'in:adelanto,saldo,otro'],
        ]);

        $pagos = Pago::with(['pedido:id,codigo,tipo,user_id,vestimenta_id,monto_total', 'pedido.cliente:id,name,telefono', 'pedido.vestimenta:id,nombre', 'registradoPor:id,name'])
            ->where('metodo', 'qr')
            ->when($datos['tipo'] ?? 'adelanto', fn ($q, $t) => $q->where('tipo', $t))
            ->when($datos['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha_pago', '>=', $d))
            ->when($datos['hasta'] ?? null, fn ($q, $d) => $q->whereDate('fecha_pago', '<=', $d))
            ->when($datos['q'] ?? null, fn ($q, $t) => $q->whereHas('pedido', fn ($p) => $p->where('codigo', 'like', "%{$t}%")
                ->orWhereHas('cliente', fn ($c) => $c->whereRaw('lower(name) like ?', ['%'.mb_strtolower($t).'%']))))
            ->orderByDesc('fecha_pago')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $porRevisar = Pedido::with(['cliente:id,name,telefono', 'vestimenta:id,nombre'])
            ->where('comprobante_estado', 'pendiente')
            ->orderByDesc('comprobante_en')->get(['id', 'codigo', 'user_id', 'vestimenta_id', 'monto_total', 'comprobante', 'comprobante_en', 'estado']);

        return response()->json([
            'pagos' => $pagos,
            'total' => (float) Pago::where('metodo', 'qr')->where('tipo', $datos['tipo'] ?? 'adelanto')->sum('monto'),
            'por_revisar' => $porRevisar,
        ]);
    }
}
