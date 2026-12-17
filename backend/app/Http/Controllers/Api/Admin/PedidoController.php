<?php

namespace App\Http\Controllers\Api\Admin;

use App\Support\Hoy;
use App\Http\Controllers\Controller;
use App\Http\Requests\PagoRequest;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Garantia;
use App\Support\ReglasGarantia;
use App\Services\PedidoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            'comprobante' => ['nullable', 'boolean'],
        ]);

        $pedidos = Pedido::with(['vestimenta:id,nombre,tipo', 'cliente:id,name,email,telefono', 'garantia', 'eventoRelacionado'])
            ->withSum('pagos', 'monto')
            ->when($request->boolean('comprobante'), fn ($q) => $q->where('estado', 'pendiente')->whereNotNull('comprobante_en'))
            ->when($request->tipo, fn ($q, $t) => $q->where('tipo', $t))
            ->when($request->grupo, fn ($q, $g) => $q->where('grupo', $g))
            ->when($request->estado === 'atrasados', fn ($q) => $q->atrasados())
            ->when($request->estado === 'activos', fn ($q) => $q->enCurso())
            ->when($request->estado && ! in_array($request->estado, ['atrasados', 'activos'], true), fn ($q) => $q->where('estado', $request->estado))
            ->when($request->desde, fn ($q, $d) => $q->whereDate('fecha_entrega', '>=', $d))
            ->when($request->hasta, fn ($q, $h) => $q->whereDate('fecha_entrega', '<=', $h))
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w
                ->whereRaw('lower(otro_evento) like ?', ['%'.mb_strtolower($t).'%'])
                ->orWhereHas('eventoRelacionado', fn ($e) => $e->whereRaw('lower(nombre) like ?', ['%'.mb_strtolower($t).'%']))
                ->orWhereRaw('lower(nombre_grupo) like ?', ['%'.mb_strtolower($t).'%'])
                ->orWhereHas('cliente', fn ($c) => $c->whereRaw('lower(name) like ?', ['%'.mb_strtolower($t).'%']))))
            ->orderBy('fecha_entrega')->orderBy('id')
            ->paginate($request->integer('por_pagina', 15));
        // Regla de garantía de cada alquiler: para registrar el recojo desde la misma lista
        $pedidos->getCollection()->each(fn (Pedido $p) => $p->setAttribute('reglas_garantia', $p->esAlquiler() ? \App\Support\ReglasGarantia::de($p) : null));

        $conteo = Pedido::enCurso()->selectRaw('grupo, count(*) as total')
            ->when($request->tipo, fn ($q, $t) => $q->where('tipo', $t))->groupBy('grupo')->pluck('total', 'grupo');

        $porTipo = Pedido::enCurso()->selectRaw('tipo, count(*) as total')
            ->when($request->grupo, fn ($q, $g) => $q->where('grupo', $g))->groupBy('tipo')->pluck('total', 'tipo');

        return response()->json($pedidos->toArray() + [
            'activos_por_grupo' => ['grande' => (int) ($conteo['grande'] ?? 0), 'pequeno' => (int) ($conteo['pequeno'] ?? 0)],
            'activos_por_tipo' => ['alquiler' => (int) ($porTipo['alquiler'] ?? 0), 'confeccion' => (int) ($porTipo['confeccion'] ?? 0)],
        ]);
    }

    public function show(Pedido $pedido): JsonResponse
    {
        return response()->json($pedido->load([
            'vestimenta.danza', 'cliente:id,name,email,telefono', 'cotizacion:id,codigo', 'eventoRelacionado', 'detalles.material:id,nombre,unidad,stock',
            'historial.usuario:id,name', 'pagos.registradoPor:id,name', 'prendas:id,codigo,talla,salidas,estado',
            'garantia.quienRegistro:id,name', 'garantia.quienDevolvio:id,name',
        ])->toArray() + [
            'transiciones' => Pedido::TRANSICIONES[$pedido->tipo][$pedido->estado] ?? [],
            'adelanto_minimo' => $pedido->adelanto_requerido,
            'porcentaje_reserva' => $pedido->porcentajeAdelanto(),
            'correccion' => Pedido::CORRECCIONES[$pedido->tipo][$pedido->estado] ?? null,
            'correcciones' => Pedido::correccionesPosibles($pedido->tipo, $pedido->estado),
            'reglas_garantia' => $pedido->esAlquiler() ? ReglasGarantia::de($pedido) : null,
        ]);
    }

    public function cambiarEstado(Request $request, Pedido $pedido): JsonResponse
    {
        $datos = $request->validate([
            'estado' => ['required', Rule::in(Pedido::ESTADOS)],
            'comentario' => ['nullable', 'string', 'max:255', Rule::requiredIf($request->input('estado') === 'cancelado')],
            'recibido_por' => ['nullable', 'string', 'max:120', 'regex:/^[\pL\s\.\'-]+$/u'],
        ] + self::reglasGarantia($request->input('estado') === 'entregado' && $pedido->esAlquiler()),
            ['comentario.required' => 'Indica el motivo de la cancelación.', 'recibido_por.regex' => 'El nombre de quien recibe solo puede tener letras.'] + self::MENSAJES_GARANTIA);

        if (! empty($datos['garantia'])) {
            self::algoDejado($datos['garantia'], $pedido);
        }
        $this->servicio->cambiarEstado($pedido, $datos['estado'], $request->user(), $datos['comentario'] ?? null, $datos['recibido_por'] ?? null, $datos['garantia'] ?? null);

        return response()->json(['message' => 'Estado actualizado a "'.Pedido::NOMBRES_ESTADO[$datos['estado']].'". Se avisó al cliente por correo.']);
    }

    private const MENSAJES_GARANTIA = [
        'garantia.required' => 'Registra la garantía que deja el cliente antes de entregar los trajes.',
        'garantia.tipo_documento.required' => 'Elige qué documento deja el cliente (o "Ningún documento").',
        'garantia.tipo_documento.in' => 'Elige un tipo de documento de la lista.',
        'garantia.monto_efectivo.integer' => 'El efectivo de la garantía va en bolivianos enteros.',
        'garantia.monto_efectivo.min' => 'El efectivo no puede ser negativo.',
    ];

    /** Reglas de la garantía (solo el tipo de documento: nunca su número ni sus datos). */
    private static function reglasGarantia(bool $obligatoria): array
    {
        return [
            'garantia' => [$obligatoria ? 'required' : 'nullable', 'array'],
            'garantia.tipo_documento' => ['required_with:garantia', Rule::in(array_keys(Garantia::DOCUMENTOS))],
            'garantia.objetos_dejados' => ['nullable', 'string', 'max:255'],
            'garantia.monto_efectivo' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'garantia.observaciones' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** Valida la garantía según el tamaño del grupo (pequeño: documento; grande: carnet del encargado + efectivo por prenda). */
    private static function algoDejado(array $g, Pedido $pedido): void
    {
        if ($error = ReglasGarantia::error($pedido, $g)) {
            throw ValidationException::withMessages(['garantia.tipo_documento' => $error]);
        }
    }

    /** PATCH /admin/pedidos/{id}/garantia — corrige los datos de la garantía registrada. */
    public function garantia(Request $request, Pedido $pedido): JsonResponse
    {
        $g = $pedido->garantia;
        abort_unless($pedido->esAlquiler(), 422, 'Solo los alquileres llevan garantía.');
        abort_if(! $g && $pedido->estado !== 'entregado', 422, 'La garantía se registra al entregar los trajes (botón «Registrar recojo»).');
        abort_if($g?->devuelta_en, 422, 'La garantía ya fue devuelta al cliente.');
        $datos = $request->validate(self::reglasGarantia(true), self::MENSAJES_GARANTIA)['garantia'];
        self::algoDejado($datos, $pedido);
        if (! $g) {
            // Alquiler entregado sin garantía anotada (p. ej. antes de existir el módulo): se registra ahora
            $g = $pedido->garantia()->create([
                'tipo_documento' => $datos['tipo_documento'],
                'objetos_dejados' => trim((string) ($datos['objetos_dejados'] ?? '')) ?: null,
                'monto_efectivo' => (int) ($datos['monto_efectivo'] ?? 0),
                'observaciones' => trim((string) ($datos['observaciones'] ?? '')) ?: null,
                'registrada_en' => now(), 'registrada_por' => $request->user()->id,
            ]);
            $pedido->historial()->create(['estado' => $pedido->estado, 'user_id' => $request->user()->id, 'comentario' => 'Se registró la garantía: '.$g->resumen()]);
            \App\Services\Notificador::enviar($pedido->cliente, new \App\Notifications\PedidoModificado($pedido->load('vestimenta'), 'Registro de tu garantía', [['Garantía', 'Sin registrar', $g->resumen()]]));

            return response()->json(['message' => 'Garantía registrada. Se avisó al cliente por correo.']);
        }
        $antes = ['Documento' => $g->documento, 'Efectivo' => 'Bs '.number_format((float) $g->monto_efectivo, 0, ',', '.'), 'Objetos' => $g->objetos_dejados ?: 'ninguno', 'Observaciones' => $g->observaciones ?: '—'];
        $g->update([
            'tipo_documento' => $datos['tipo_documento'],
            'objetos_dejados' => trim((string) ($datos['objetos_dejados'] ?? '')) ?: null,
            'monto_efectivo' => (int) ($datos['monto_efectivo'] ?? 0),
            'observaciones' => trim((string) ($datos['observaciones'] ?? '')) ?: null,
        ]);
        $pedido->historial()->create(['estado' => $pedido->estado, 'user_id' => $request->user()->id, 'comentario' => 'Se corrigió la garantía: '.$g->resumen()]);
        $g->refresh();
        $ahora = ['Documento' => $g->documento, 'Efectivo' => 'Bs '.number_format((float) $g->monto_efectivo, 0, ',', '.'), 'Objetos' => $g->objetos_dejados ?: 'ninguno', 'Observaciones' => $g->observaciones ?: '—'];
        $cambios = collect($ahora)->filter(fn ($v, $k) => $v !== $antes[$k])->map(fn ($v, $k) => [$k.' de la garantía', $antes[$k], $v])->values()->all();
        if ($cambios) {
            \App\Services\Notificador::enviar($pedido->cliente, new \App\Notifications\PedidoModificado($pedido->load('vestimenta'), 'Corrección de tu garantía', $cambios));
        }

        return response()->json(['message' => 'Garantía actualizada. Se avisó al cliente por correo.']);
    }

    /** PATCH /admin/pedidos/{id}/corregir — deshace "Entregado" o "Devuelto" registrado por error. */
    public function corregir(Request $request, Pedido $pedido): JsonResponse
    {
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:255'],
            'estado' => ['nullable', 'string', Rule::in(Pedido::correccionesPosibles($pedido->tipo, $pedido->estado))],
        ], ['motivo.required' => 'Explica por qué se corrige el estado.', 'estado.in' => 'Ese estado no se puede elegir para este pedido.']);
        $this->servicio->corregirEstado($pedido, $request->user(), $datos['motivo'], $datos['estado'] ?? null);

        return response()->json(['message' => 'Estado corregido a "'.Pedido::NOMBRES_ESTADO[$pedido->estado].'". Se avisó al cliente por correo.']);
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

        return response()->json(['message' => 'Registro de entrega actualizado. Se avisó al cliente por correo.']);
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
        // En un pedido entregado o devuelto solo se puede anular el cobro del recargo por atraso
        abort_if(in_array($pedido->estado, ['entregado', 'devuelto'], true) && $pago->tipo !== 'recargo', 422, 'No se pueden anular cobros de un pedido ya entregado.');
        abort_if($pedido->estado !== 'pendiente' && $pedido->total_pagado - $pago->monto < $pedido->adelanto_requerido, 422,
            'Este cobro es el adelanto de la reserva. Para anularlo, primero cancela el pedido.');
        $pagadoAntes = (float) $pedido->total_pagado;
        $saldoAntes = max(0, (float) $pedido->saldo);
        $detalle = 'Bs '.number_format((float) $pago->monto, 0, ',', '.').' ('.(\App\Models\Pago::TIPOS[$pago->tipo] ?? $pago->tipo).', '.$pago->metodo.', '.$pago->fecha_pago?->format('d/m/Y').')';
        $pago->delete();
        $pedido->refresh()->load(['vestimenta', 'cliente', 'pagos']);
        $pedido->historial()->create(['estado' => $pedido->estado, 'user_id' => request()->user()->id, 'comentario' => 'Cobro anulado: '.$detalle]);
        \App\Services\Notificador::enviar($pedido->cliente, new \App\Notifications\PedidoModificado($pedido, 'Cobro anulado', [
            ['Cobro', $detalle, 'Anulado'],
            ['Total pagado', 'Bs '.number_format($pagadoAntes, 0, ',', '.'), 'Bs '.number_format((float) $pedido->total_pagado, 0, ',', '.')],
            ['Saldo pendiente', 'Bs '.number_format($saldoAntes, 0, ',', '.'), 'Bs '.number_format(max(0, (float) $pedido->saldo), 0, ',', '.')],
        ]));

        return response()->json(['message' => 'Cobro anulado. Se avisó al cliente por correo.']);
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
                'fecha_pago' => Hoy::fecha(), 'referencia' => ($datos['referencia'] ?? null) ?: "Comprobante QR verificado ({$pedido->codigo})",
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
