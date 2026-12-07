<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PagoRequest;
use App\Models\Pago;
use App\Models\Pedido;
use App\Services\PedidoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PedidoController extends Controller
{
    public function __construct(private PedidoService $servicio) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'tipo' => ['nullable', Rule::in(array_keys(Pedido::TIPOS))],
            'grupo' => ['nullable', Rule::in(['grande', 'pequeno'])],
            'estado' => ['nullable', Rule::in([...Pedido::ESTADOS, 'atrasados', 'activos'])],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'q' => ['nullable', 'string', 'max:80'],
            'con_saldo' => ['nullable', 'boolean'],
            'tienda_id' => ['nullable', 'string', 'max:10'],
            'comprobante' => ['nullable', 'boolean'],
        ]);

        $pedidos = Pedido::with(['vestimenta:id,nombre,tipo', 'cliente:id,name,email,telefono', 'tienda:id,nombre'])
            ->withSum('pagos', 'monto')
            ->when($request->tienda_id, fn ($q, $t) => $t === 'propio' ? $q->whereNull('tienda_id') : $q->where('tienda_id', (int) $t))
            ->when($request->boolean('comprobante'), fn ($q) => $q->where('estado', 'pendiente')->whereNotNull('comprobante_en'))
            ->when($request->tipo, fn ($q, $t) => $q->where('tipo', $t))
            ->when($request->grupo, fn ($q, $g) => $q->where('grupo', $g))
            ->when($request->estado === 'atrasados', fn ($q) => $q->atrasados())
            ->when($request->estado === 'activos', fn ($q) => $q->enCurso())
            ->when($request->estado && ! in_array($request->estado, ['atrasados', 'activos'], true), fn ($q) => $q->where('estado', $request->estado))
            ->when($request->desde, fn ($q, $d) => $q->whereDate('fecha_entrega', '>=', $d))
            ->when($request->hasta, fn ($q, $h) => $q->whereDate('fecha_entrega', '<=', $h))
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w
                ->whereRaw('lower(evento) like ?', ['%'.mb_strtolower($t).'%'])
                ->orWhereRaw('lower(nombre_grupo) like ?', ['%'.mb_strtolower($t).'%'])
                ->orWhereHas('cliente', fn ($c) => $c->whereRaw('lower(name) like ?', ['%'.mb_strtolower($t).'%']))))
            ->orderBy('fecha_entrega')->orderBy('id')
            ->paginate($request->integer('por_pagina', 15));

        $conteo = Pedido::enCurso()->selectRaw('grupo, count(*) as total')
            ->when($request->tipo, fn ($q, $t) => $q->where('tipo', $t))->groupBy('grupo')->pluck('total', 'grupo');

        return response()->json($pedidos->toArray() + ['activos_por_grupo' => ['grande' => (int) ($conteo['grande'] ?? 0), 'pequeno' => (int) ($conteo['pequeno'] ?? 0)]]);
    }

    public function show(Pedido $pedido): JsonResponse
    {
        return response()->json($pedido->load([
            'vestimenta.danza', 'cliente:id,name,email,telefono', 'cotizacion:id,codigo', 'tienda:id,nombre,telefono,comision', 'detalles.material:id,nombre,unidad,stock',
            'historial.usuario:id,name', 'pagos.registradoPor:id,name', 'prendas:id,codigo,talla,salidas,estado',
        ])->toArray() + [
            'transiciones' => Pedido::TRANSICIONES[$pedido->tipo][$pedido->estado] ?? [],
            'adelanto_minimo' => $pedido->adelanto_requerido,
            'porcentaje_reserva' => (float) config('folkcost.porcentaje_reserva'),
            'correccion' => Pedido::CORRECCIONES[$pedido->tipo][$pedido->estado] ?? null,
        ]);
    }

    public function cambiarEstado(Request $request, Pedido $pedido): JsonResponse
    {
        $datos = $request->validate([
            'estado' => ['required', Rule::in(Pedido::ESTADOS)],
            'comentario' => ['nullable', 'string', 'max:255', Rule::requiredIf($request->input('estado') === 'cancelado')],
            'recibido_por' => ['nullable', 'string', 'max:120', 'regex:/^[\pL\s\.\'-]+$/u'],
        ], ['comentario.required' => 'Indica el motivo de la cancelación.', 'recibido_por.regex' => 'El nombre de quien recibe solo puede tener letras.']);

        $this->servicio->cambiarEstado($pedido, $datos['estado'], $request->user(), $datos['comentario'] ?? null, $datos['recibido_por'] ?? null);

        return response()->json(['message' => 'Estado actualizado a "'.Pedido::NOMBRES_ESTADO[$datos['estado']].'".']);
    }

    /** PATCH /admin/pedidos/{id}/corregir — deshace "Entregado" o "Devuelto" registrado por error. */
    public function corregir(Request $request, Pedido $pedido): JsonResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:255']], ['motivo.required' => 'Explica por qué se corrige el estado.']);
        $this->servicio->corregirEstado($pedido, $request->user(), $datos['motivo']);

        return response()->json(['message' => 'Estado corregido a "'.Pedido::NOMBRES_ESTADO[$pedido->estado].'".']);
    }

    /** PATCH /admin/pedidos/{id}/entrega — edita el registro de la entrega. */
    public function entrega(Request $request, Pedido $pedido): JsonResponse
    {
        $datos = $request->validate([
            'entregado_en' => ['required', 'date'],
            'recibido_por' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[\pL\s\.\'-]+$/u'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ], ['recibido_por.regex' => 'El nombre de quien recibe solo puede tener letras.'], ['entregado_en' => 'fecha de entrega', 'recibido_por' => 'quién recibió']);
        $this->servicio->editarEntrega($pedido, $request->user(), $datos);

        return response()->json(['message' => 'Registro de entrega actualizado.']);
    }

    public function notas(Request $request, Pedido $pedido): JsonResponse
    {
        $pedido->update($request->validate(['notas_taller' => ['nullable', 'string', 'max:2000']]));

        return response()->json(['message' => 'Notas guardadas.']);
    }

    public function registrarPago(PagoRequest $request, Pedido $pedido): JsonResponse
    {
        $this->servicio->registrarPago($pedido, $request->user(), $request->validated());

        return response()->json(['message' => 'Cobro registrado.'], 201);
    }

    public function anularPago(Pedido $pedido, Pago $pago): JsonResponse
    {
        abort_unless($pago->pedido_id === $pedido->id, 404);
        abort_if(in_array($pedido->estado, ['entregado', 'devuelto'], true), 422, 'No se pueden anular cobros de un pedido ya entregado.');
        abort_if($pedido->estado !== 'pendiente' && $pedido->total_pagado - $pago->monto < $pedido->adelanto_requerido, 422,
            'Este cobro es el adelanto de la reserva. Para anularlo, primero cancela el pedido.');
        $pago->delete();

        return response()->json(['message' => 'Cobro anulado.']);
    }

    /**
     * POST /admin/pedidos/{p}/comprobante/aprobar {referencia?} — el taller verificó en su banco que el dinero llegó:
     * se registra el adelanto por QR, el pedido pasa a reservado y al cliente le llega su recibo por correo.
     */
    public function aprobarComprobante(Request $request, Pedido $pedido): JsonResponse
    {
        abort_unless($pedido->comprobante_estado === 'pendiente', 422, 'Este pedido no tiene un comprobante por verificar.');
        $datos = $request->validate(['referencia' => ['nullable', 'string', 'max:100']]);

        DB::transaction(function () use ($pedido, $request, $datos) {
            $monto = $pedido->estado === 'pendiente' ? max(1, $pedido->adelanto_requerido - $pedido->total_pagado) : $pedido->saldo;
            $this->servicio->registrarPago($pedido, $request->user(), [
                'tipo' => $pedido->estado === 'pendiente' ? 'adelanto' : 'saldo', 'metodo' => 'qr', 'monto' => $monto,
                'fecha_pago' => now()->toDateString(), 'referencia' => ($datos['referencia'] ?? null) ?: "Comprobante QR verificado ({$pedido->codigo})",
            ]);
            $pedido->update(['comprobante_estado' => 'aprobado', 'comprobante_revisado_en' => now(), 'comprobante_motivo' => null]);
            $pedido->historial()->create(['estado' => $pedido->fresh()->estado, 'user_id' => $request->user()->id, 'comentario' => 'Comprobante verificado y aprobado por el taller.']);
        });

        return response()->json(['message' => 'Comprobante aprobado: el pedido quedó reservado y se envió el recibo al cliente.']);
    }

    /** POST /admin/pedidos/{p}/comprobante/rechazar {motivo} — el comprobante es falso o no coincide: se avisa al cliente. */
    public function rechazarComprobante(Request $request, Pedido $pedido): JsonResponse
    {
        abort_unless($pedido->comprobante_estado === 'pendiente', 422, 'Este pedido no tiene un comprobante por verificar.');
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:255']], [], ['motivo' => 'motivo del rechazo']);

        $pedido->update(['comprobante_estado' => 'rechazado', 'comprobante_motivo' => $datos['motivo'], 'comprobante_revisado_en' => now()]);
        $pedido->historial()->create(['estado' => $pedido->estado, 'user_id' => $request->user()->id, 'comentario' => 'Comprobante rechazado: '.$datos['motivo']]);
        \App\Services\Notificador::enviar($pedido->cliente, new \App\Notifications\ComprobanteRechazado($pedido));

        return response()->json(['message' => 'Comprobante rechazado. Se avisó al cliente para que suba otro.']);
    }

    /** GET /admin/comprobantes-por-verificar?tipo= — comprobantes que esperan la revisión del taller. */
    public function porVerificar(Request $request): JsonResponse
    {
        return response()->json(Pedido::with(['cliente:id,name,telefono', 'vestimenta:id,nombre'])
            ->where('comprobante_estado', 'pendiente')
            ->when($request->tipo, fn ($q, $t) => $q->where('tipo', $t))
            ->orderBy('comprobante_en')->get());
    }
}
