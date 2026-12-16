<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pagos: registro de SOLO LECTURA de todos los cobros (QR, efectivo, transferencia; adelantos y saldos).
 * No hay rutas para editar ni borrar desde aquí: un cobro se anula desde el pedido, que avisa al cliente.
 * Arriba muestra lo que espera revisión: comprobantes de reservas y adelantos de confección por aceptar.
 */
class PagoController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'q' => ['nullable', 'string', 'max:80'],
            'tipo' => ['nullable', 'in:adelanto,saldo,recargo,otro'],
            'metodo' => ['nullable', 'in:efectivo,transferencia,qr'],
            'servicio' => ['nullable', 'in:alquiler,confeccion'],
        ]);
        $filtrar = fn ($q) => $q
            ->when($datos['metodo'] ?? null, fn ($q, $m) => $q->where('metodo', $m))
            ->when($datos['tipo'] ?? null, fn ($q, $t) => $q->where('tipo', $t))
            ->when($datos['servicio'] ?? null, fn ($q, $s) => $q->whereHas('pedido', fn ($p) => $p->where('tipo', $s)))
            ->when($datos['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha_pago', '>=', $d))
            ->when($datos['hasta'] ?? null, fn ($q, $d) => $q->whereDate('fecha_pago', '<=', $d))
            ->when($datos['q'] ?? null, fn ($q, $t) => $q->whereHas('pedido', fn ($p) => $p->where('codigo', 'like', "%{$t}%")
                ->orWhereHas('cliente', fn ($c) => $c->whereRaw('lower(name) like ?', ['%'.mb_strtolower($t).'%']))));

        $pagos = $filtrar(Pago::with(['pedido:id,codigo,tipo,user_id,vestimenta_id,monto_total', 'pedido.cliente:id,name,telefono', 'pedido.vestimenta:id,nombre', 'registradoPor:id,name']))
            ->orderByDesc('fecha_pago')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        $porRevisar = Pedido::with(['cliente:id,name,telefono', 'vestimenta:id,nombre'])
            ->where('comprobante_estado', 'pendiente')
            ->orderByDesc('comprobante_en')->get(['id', 'codigo', 'user_id', 'vestimenta_id', 'monto_total', 'comprobante', 'comprobante_en', 'estado']);

        return response()->json([
            'pagos' => $pagos,
            'total' => (float) $filtrar(Pago::query())->sum('monto'),
            'por_metodo' => $filtrar(Pago::query())->selectRaw('metodo, sum(monto) as total')->groupBy('metodo')->pluck('total', 'metodo')->map(fn ($v) => (float) $v),
            'por_revisar' => $porRevisar,
        ]);
    }
}
