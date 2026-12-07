<?php

namespace App\Services;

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
 *  3. El cliente la acepta (se crea el pedido de confección) o la rechaza.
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

        $cot = DB::transaction(function () use ($cliente, $vestimenta, $datos, $tallas, $cantidad, $elecciones, $c, $fecha) {
            $cot = Cotizacion::create([
                'codigo' => 'TMP-'.uniqid(), 'user_id' => $cliente->id, 'vestimenta_id' => $vestimenta->id,
                'nombre_grupo' => $datos['nombre_grupo'] ?? null, 'evento' => $datos['evento'] ?? null, 'grupo' => $c['grupo'],
                'cantidad' => $cantidad, 'tallas' => $tallas, 'elecciones' => $elecciones ?: null, 'calculo' => $c,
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
        return Cotizacion::where('estado', 'enviada')->whereDate('valida_hasta', '<', now()->toDateString())->update(['estado' => 'vencida']);
    }
}
