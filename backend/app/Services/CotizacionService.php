<?php

namespace App\Services;

use App\Support\Hoy;
use App\Models\Cotizacion;
use App\Models\User;
use App\Models\Vestimenta;
use App\Notifications\CotizacionEnviada;
use App\Notifications\CotizacionRespondida;
use App\Notifications\CotizacionSolicitada;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Confección por cantidad:
 *  1. El cliente solicita (modelo, prendas por talla, materiales, fecha). El sistema calcula un precio estimado.
 *  2. El taller revisa, puede ajustar el precio por prenda y la envía (vale N días).
 *  3. El cliente paga el adelanto (10 %) por QR y sube el comprobante → queda "en revisión".
 *  4. El administrador acepta el adelanto: la cotización queda aceptada, se crea el pedido de confección,
 *     se registra el cobro y el pedido pasa a Pedidos (confirmado). Si no lo puede verificar, lo rechaza con un motivo.
 */
class CotizacionService
{
    public function __construct(private Cotizador $cotizador, private PedidoService $pedidos) {}

    public function solicitar(User $cliente, Vestimenta $vestimenta, array $datos): Cotizacion
    {
        if (! $vestimenta->activo) {
            throw ValidationException::withMessages(['vestimenta_id' => 'Este traje ya no está disponible.']);
        }
        $tallas = $this->pedidos->tallas($vestimenta, $datos['tallas'] ?? []);
        $cantidad = array_sum($tallas);

        $minimo = now()->addDays($vestimenta->dias_confeccion)->startOfDay();
        $fecha = Carbon::parse($datos['fecha_requerida'])->startOfDay();
        if ($fecha->lt($minimo)) {
            throw ValidationException::withMessages(['fecha_requerida' => "La confección de este traje toma {$vestimenta->dias_confeccion} días: la fecha más cercana es el {$minimo->format('d/m/Y')}."]);
        }

        $elecciones = $datos['elecciones'] ?? [];
        $c = $this->cotizador->confeccion($vestimenta, $cantidad, $elecciones);
        $colores = $this->cotizador->diseno($c['lineas'], $datos['colores'] ?? []);

        $cot = DB::transaction(function () use ($cliente, $vestimenta, $datos, $tallas, $cantidad, $elecciones, $colores, $c, $fecha) {
            $cot = Cotizacion::create([
                'codigo' => 'TMP-'.uniqid(), 'user_id' => $cliente->id, 'vestimenta_id' => $vestimenta->id,
                'nombre_grupo' => $datos['nombre_grupo'] ?? null, ...\App\Models\Evento::resolver(isset($datos['evento_id']) ? (int) $datos['evento_id'] : null, $datos['evento'] ?? null), 'grupo' => $c['grupo'],
                'cantidad' => $cantidad, 'tallas' => $tallas, 'elecciones' => $elecciones ?: null, 'colores' => $colores ?: null, 'calculo' => $c,
                'precio_calculado' => $c['precio_calculado'], 'ajuste' => 0, 'precio_unitario' => $c['precio_unitario'],
                'monto_total' => $c['monto_total'], 'fecha_requerida' => $fecha->toDateString(), 'notas_cliente' => $datos['notas_cliente'] ?? null,
                'estado' => 'solicitada',
            ]);
            $cot->update(['codigo' => sprintf('COT-%s-%04d', now()->year, $cot->id)]);

            return $cot;
        });

        $cot->load(['cliente', 'vestimenta']);
        Notificador::enviar(User::where('rol', User::ROL_ADMIN)->where('activo', true)->get(), new CotizacionSolicitada($cot));

        return $cot;
    }

    /** El taller recalcula con los precios de hoy, aplica su ajuste y la envía al cliente. */
    public function enviar(Cotizacion $cot, array $datos): Cotizacion
    {
        if (! in_array($cot->estado, ['solicitada', 'enviada', 'vencida'], true)) {
            throw ValidationException::withMessages(['estado' => 'Esta cotización ya fue respondida por el cliente.']);
        }

        $c = $this->cotizador->confeccion($cot->vestimenta, $cot->cantidad, $cot->elecciones ?? [], (float) ($datos['ajuste'] ?? 0));
        $dias = (int) config('folkcost.dias_validez_cotizacion');
        $cot->update([
            'calculo' => $c, 'precio_calculado' => $c['precio_calculado'], 'ajuste' => $c['ajuste'],
            'precio_unitario' => $c['precio_unitario'], 'monto_total' => $c['monto_total'],
            'mensaje_taller' => $datos['mensaje_taller'] ?? null,
            'fecha_requerida' => $datos['fecha_requerida'] ?? $cot->fecha_requerida,
            'valida_hasta' => now()->addDays($dias)->toDateString(), 'estado' => 'enviada', 'enviada_en' => now(),
        ]);

        $cot->load(['cliente', 'vestimenta']);
        Notificador::enviar($cot->cliente, new CotizacionEnviada($cot));

        return $cot;
    }

    /** El cliente acepta (se crea el pedido de confección) o rechaza. */
    public function responder(Cotizacion $cot, User $cliente, bool $acepta): Cotizacion
    {
        $this->marcarVencidas();
        $cot->refresh();
        if ($cot->estado === 'vencida') {
            throw ValidationException::withMessages(['estado' => 'Esta cotización venció. Pide al taller que te la vuelva a enviar.']);
        }
        if ($cot->adelanto_enviado_en && ! $cot->adelanto_en) {
            throw ValidationException::withMessages(['estado' => 'Tu adelanto está en revisión: espera la respuesta del taller.']);
        }
        if ($cot->estado !== 'enviada') {
            throw ValidationException::withMessages(['estado' => $cot->estado === 'solicitada'
                ? 'El taller todavía está preparando tu cotización.'
                : 'Ya respondiste esta cotización.']);
        }

        DB::transaction(function () use ($cot, $cliente, $acepta) {
            $cot->update(['estado' => $acepta ? 'aceptada' : 'rechazada', 'respondida_en' => now()]);
            if ($acepta) {
                $this->pedidos->crearConfeccion($cot, $cliente);
            }
        });

        $cot->load(['cliente', 'vestimenta', 'pedido']);
        Notificador::enviar(User::where('rol', User::ROL_ADMIN)->where('activo', true)->get(), new CotizacionRespondida($cot));

        return $cot;
    }

    /** Las cotizaciones enviadas cuya validez pasó quedan como vencidas. */
    public function marcarVencidas(): int
    {
        // Una cotización con el adelanto en revisión no vence: el cliente ya pagó dentro del plazo
        return Cotizacion::where('estado', 'enviada')->whereNull('adelanto_enviado_en')
            ->whereDate('valida_hasta', '<', Hoy::fecha())->update(['estado' => 'vencida']);
    }

    /**
     * El cliente pagó el adelanto: guarda el comprobante (foto) o la transacción del banco y lo deja EN REVISIÓN.
     * Todavía no se registra ningún cobro: eso lo hace el administrador al aceptar.
     */
    public function enviarAdelanto(Cotizacion $cot, ?string $comprobante, ?string $referencia = null): Cotizacion
    {
        if ($cot->adelanto_en) {
            throw ValidationException::withMessages(['adelanto' => 'El adelanto de esta cotización ya fue aceptado.']);
        }
        if ($cot->adelanto_enviado_en) {
            throw ValidationException::withMessages(['adelanto' => 'Tu adelanto ya está en revisión. El taller te avisará por correo.']);
        }
        if (! in_array($cot->estado, ['enviada', 'aceptada'], true)) {
            throw ValidationException::withMessages(['adelanto' => $cot->estado === 'solicitada'
                ? 'El adelanto se habilita cuando el taller te envíe el precio final.'
                : 'Esta cotización ya no está vigente.']);
        }
        $anterior = $cot->adelanto_comprobante;
        $cot->update([
            'adelanto_comprobante' => $comprobante, 'adelanto_referencia' => $referencia,
            'adelanto_enviado_en' => now(), 'adelanto_motivo_rechazo' => null,
        ]);
        if ($anterior && $anterior !== $comprobante) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($anterior);
        }
        Notificador::enviar(User::where('rol', User::ROL_ADMIN)->where('activo', true)->get(), new \App\Notifications\AdelantoConfeccionPorAceptar($cot));

        return $cot;
    }

    /** El administrador acepta el adelanto: se crea/confirma el pedido de confección y se registra el cobro. */
    public function aceptarAdelanto(Cotizacion $cot, User $admin): Cotizacion
    {
        if ($cot->adelanto_en || ! $cot->adelanto_enviado_en) {
            throw ValidationException::withMessages(['adelanto' => 'Esta cotización no tiene un adelanto por aceptar.']);
        }

        DB::transaction(function () use (&$cot, $admin) {
            $cot = Cotizacion::with('cliente')->lockForUpdate()->findOrFail($cot->id);
            if ($cot->estado === 'enviada') {
                $cot->update(['estado' => 'aceptada', 'respondida_en' => now()]);
                $this->pedidos->crearConfeccion($cot, $cot->cliente);
            }
            $pedido = $cot->pedido()->firstOrFail();
            $monto = (float) $cot->adelanto_requerido;
            if ($pedido->estado === 'pendiente') {
                $this->pedidos->registrarPago($pedido, $admin, [
                    'tipo' => 'adelanto', 'metodo' => 'qr', 'monto' => max($monto, $pedido->adelanto_requerido - $pedido->total_pagado),
                    'fecha_pago' => Hoy::fecha(),
                    'referencia' => $cot->adelanto_referencia ?: "Comprobante QR verificado ({$cot->codigo})",
                ]);
            }
            $pedido->update(['comprobante' => $cot->adelanto_comprobante, 'comprobante_en' => $cot->adelanto_enviado_en,
                'comprobante_estado' => 'aprobado', 'comprobante_revisado_en' => now()]);
            $pedido->historial()->create(['estado' => $pedido->fresh()->estado, 'user_id' => $admin->id,
                'comentario' => "Adelanto de la cotización {$cot->codigo} aceptado por el taller."]);
            $cot->update(['adelanto_monto' => $monto, 'adelanto_en' => now()]);
        });

        $cot->refresh()->load(['cliente', 'vestimenta', 'pedido']);
        Notificador::enviar($cot->cliente, new \App\Notifications\AdelantoConfeccionRevisado($cot, true));

        return $cot;
    }

    /** El administrador no pudo verificar el pago: el cliente debe subir otro comprobante. */
    public function rechazarAdelanto(Cotizacion $cot, string $motivo): Cotizacion
    {
        if ($cot->adelanto_en || ! $cot->adelanto_enviado_en) {
            throw ValidationException::withMessages(['adelanto' => 'Esta cotización no tiene un adelanto por revisar.']);
        }
        $archivo = $cot->adelanto_comprobante;
        $cot->update(['adelanto_comprobante' => null, 'adelanto_referencia' => null, 'adelanto_enviado_en' => null, 'adelanto_motivo_rechazo' => $motivo]);
        if ($archivo) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($archivo);
        }
        Notificador::enviar($cot->cliente, new \App\Notifications\AdelantoConfeccionRevisado($cot, false));

        return $cot;
    }
}
