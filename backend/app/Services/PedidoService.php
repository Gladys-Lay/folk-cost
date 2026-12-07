<?php

namespace App\Services;

use App\Models\Cotizacion;
use App\Models\Evento;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Prenda;
use App\Models\User;
use App\Models\Vestimenta;
use App\Notifications\NuevoPedidoAdmin;
use App\Notifications\PagoRegistrado;
use App\Notifications\PedidoEstadoActualizado;
use App\Notifications\PedidoRegistrado;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pedidos de ALQUILER:
 *  1. El cliente lo solicita (pendiente). Todavía no aparta prendas.
 *  2. El taller registra el adelanto (30 % del total) → reservado: se apartan las prendas y dejan de verse en el catálogo.
 *  3. Entregado (el cliente se lleva los trajes, saldo pagado) → devuelto: vuelven al catálogo con una salida más.
 *
 * Pedidos de CONFECCIÓN (nacen de una cotización aceptada):
 *  pendiente → reservado (adelanto) → en confección (descuenta materiales) → listo → entregado.
 */
class PedidoService
{
    public function __construct(private Cotizador $cotizador) {}

    public function registrar(User $cliente, Vestimenta $vestimenta, array $datos): Pedido
    {
        $pedido = DB::transaction(fn () => $this->crear($cliente, $vestimenta, $datos));
        $this->notificar($cliente, [$pedido]);

        return $pedido;
    }

    /** Prendas disponibles por talla para una salida: ['S' => 3, 'M' => 5, ...]. */
    public static function disponiblesPorTalla(Vestimenta $vestimenta, int $salida): array
    {
        return $vestimenta->prendas()->disponiblesEnSalida($salida)
            ->selectRaw('talla, count(*) as total')->groupBy('talla')->pluck('total', 'talla')
            ->map(fn ($n) => (int) $n)->all();
    }

    /** Solicitud de alquiler: solo prendas disponibles de la salida elegida. */
    private function crear(User $cliente, Vestimenta $vestimenta, array $datos): Pedido
    {
        if (! $vestimenta->activo) {
            throw ValidationException::withMessages(['vestimenta_id' => 'Este traje ya no está disponible.']);
        }

        $salida = (int) ($datos['salida'] ?? 1);
        $tallas = $this->tallas($vestimenta, $datos['tallas'] ?? []);
        $cantidad = array_sum($tallas);

        $entrega = Carbon::parse($datos['fecha_entrega'])->startOfDay();
        $devolucion = Carbon::parse($datos['fecha_devolucion'])->startOfDay();
        if ($entrega->lte(now()->startOfDay())) {
            throw ValidationException::withMessages(['fecha_entrega' => 'El día de recojo debe ser desde mañana.']);
        }
        $max = config('folkcost.dias_max_flete');
        if ($devolucion->lt($entrega) || $entrega->diffInDays($devolucion) > $max) {
            throw ValidationException::withMessages(['fecha_devolucion' => "La devolución debe ser entre el día de recojo y {$max} días después."]);
        }

        $hay = self::disponiblesPorTalla($vestimenta, $salida);
        foreach ($tallas as $talla => $n) {
            if (($hay[$talla] ?? 0) < $n) {
                throw ValidationException::withMessages(['tallas' => 'Solo hay '.($hay[$talla] ?? 0)." prenda(s) talla {$talla} en ".Prenda::nombreSalida($salida).'.']);
            }
        }

        $c = $this->cotizador->alquiler($vestimenta, $tallas, $salida);
        $evento = ! empty($datos['evento_id']) ? Evento::find($datos['evento_id']) : null;
        $tienda = $vestimenta->tienda;
        $comision = $tienda ? (float) round($c['monto_total'] * $tienda->comision) : 0;  // en bolivianos enteros

        $pedido = Pedido::create([
            'codigo' => 'TMP-'.uniqid(), 'tipo' => 'alquiler', 'user_id' => $cliente->id, 'vestimenta_id' => $vestimenta->id,
            'tienda_id' => $tienda?->id, 'evento_id' => $evento?->id,
            'grupo' => $c['grupo'], 'salida' => $c['salida'], 'nombre_grupo' => $datos['nombre_grupo'] ?? null, 'evento' => $evento?->nombre ?? ($datos['evento'] ?? null),
            'cantidad' => $cantidad, 'tallas' => $tallas, 'precio_flete' => $c['precio_flete'], 'precios_tallas' => $c['precios_tallas'],
            'precio_unitario' => $c['precio_unitario'], 'descuento' => $c['descuento'], 'monto_total' => $c['monto_total'],
            'comision_porcentaje' => $tienda?->comision ?? 0, 'comision' => $comision,
            'fecha_entrega' => $entrega->toDateString(), 'fecha_devolucion' => $devolucion->toDateString(),
            'estado' => 'pendiente', 'notas_cliente' => $datos['notas_cliente'] ?? null,
        ]);
        $pedido->update(['codigo' => sprintf('ALQ-%s-%04d', now()->year, $pedido->id)]);
        $pedido->historial()->create(['estado' => 'pendiente', 'user_id' => $cliente->id, 'comentario' => 'Solicitud de alquiler registrada']);

        return $pedido;
    }

    /** Tallas con cantidad > 0, validadas según la categoría (infantiles o S-XL). */
    public function tallas(Vestimenta $vestimenta, array $tallas): array
    {
        $validas = $vestimenta->tallas;
        $tallas = collect($tallas)->map(fn ($n) => (int) $n)->filter(fn ($n) => $n > 0)->all();
        if ($otras = array_diff(array_map('strval', array_keys($tallas)), $validas)) {
            throw ValidationException::withMessages(['tallas' => 'La talla '.implode(', ', $otras).' no corresponde a este traje. Tallas: '.implode(', ', $validas).'.']);
        }
        if (array_sum($tallas) < 1) {
            throw ValidationException::withMessages(['tallas' => 'Indica cuántas prendas necesitas en cada talla.']);
        }
        uksort($tallas, fn ($a, $b) => array_search((string) $a, $validas) <=> array_search((string) $b, $validas));

        return array_combine(array_map('strval', array_keys($tallas)), array_values($tallas));
    }

    /** Cuando el cliente acepta una cotización se crea el pedido de confección con el precio acordado. */
    public function crearConfeccion(Cotizacion $cot, User $usuario): Pedido
    {
        $calculo = $cot->calculo;
        $pedido = Pedido::create([
            'codigo' => 'TMP-'.uniqid(), 'tipo' => 'confeccion', 'user_id' => $cot->user_id, 'vestimenta_id' => $cot->vestimenta_id,
            'cotizacion_id' => $cot->id, 'grupo' => $cot->grupo, 'nombre_grupo' => $cot->nombre_grupo, 'evento' => $cot->evento,
            'cantidad' => $cot->cantidad, 'tallas' => $cot->tallas,
            'costo_materiales' => $calculo['costo_materiales'] ?? 0, 'costo_mano_obra' => $calculo['costo_mano_obra'] ?? 0,
            'recargo_grupo' => $calculo['recargo_grupo'] ?? 0, 'ajuste' => $cot->ajuste,
            'precio_unitario' => $cot->precio_unitario, 'monto_total' => $cot->monto_total,
            'fecha_entrega' => $cot->fecha_requerida->toDateString(), 'estado' => 'pendiente', 'notas_cliente' => $cot->notas_cliente,
        ]);
        $pedido->update(['codigo' => sprintf('CON-%s-%04d', now()->year, $pedido->id)]);

        foreach ($calculo['lineas'] ?? [] as $l) {
            $pedido->detalles()->create([
                'material_id' => $l['material_id'], 'componente' => $l['componente'], 'cantidad' => $l['cantidad'],
                'precio_unitario' => $l['precio_unitario'], 'subtotal' => $l['subtotal'],
            ]);
        }
        $pedido->historial()->create(['estado' => 'pendiente', 'user_id' => $usuario->id, 'comentario' => "Cotización {$cot->codigo} aceptada"]);

        return $pedido;
    }

    /** @param  Pedido[]  $pedidos */
    private function notificar(User $cliente, array $pedidos): void
    {
        $admins = User::where('rol', User::ROL_ADMIN)->where('activo', true)->get();
        foreach ($pedidos as $pedido) {
            $pedido->load(['vestimenta.danza', 'cliente']);
            Notificador::enviar($cliente, new PedidoRegistrado($pedido));
            Notificador::enviar($admins, new NuevoPedidoAdmin($pedido));
        }
    }

    public function cambiarEstado(Pedido $pedido, string $estado, User $usuario, ?string $comentario = null, ?string $recibidoPor = null): Pedido
    {
        if ($estado === 'entregado') {
            if (! $recibidoPor || mb_strlen(trim($recibidoPor)) < 3) {
                throw ValidationException::withMessages(['recibido_por' => 'Escribe el nombre de quien recibe los trajes.']);
            }
            $pedido->recibido_por = trim($recibidoPor);
        }
        DB::transaction(fn () => $this->aplicarEstado($pedido, $estado, $usuario, $comentario));

        $pedido->load(['vestimenta.danza', 'cliente']);
        Notificador::enviar($pedido->cliente, new PedidoEstadoActualizado($pedido, $comentario));

        return $pedido;
    }

    private function aplicarEstado(Pedido $pedido, string $estado, User $usuario, ?string $comentario): void
    {
        $nombre = fn ($e) => Pedido::NOMBRES_ESTADO[$e] ?? $e;
        if (! $pedido->puedeCambiarA($estado)) {
            throw ValidationException::withMessages(['estado' => "No se puede pasar de \"{$nombre($pedido->estado)}\" a \"{$nombre($estado)}\"."]);
        }

        $minimo = $pedido->adelanto_requerido;
        $anterior = $pedido->estado;
        $extra = [];

        switch ($estado) {
            case 'reservado':
                if ($pedido->total_pagado < $minimo) {
                    throw ValidationException::withMessages(['estado' => 'Para reservar se necesita un adelanto del '.$this->pct().' % (Bs '.number_format($minimo, 0, ',', '.').').']);
                }
                if ($pedido->esAlquiler()) {
                    $this->apartarPrendas($pedido);
                }
                $extra['reservado_en'] = now();
                break;

            case 'en_confeccion':
                $this->moverInventario($pedido, 'salida', $usuario, "Confección del pedido {$pedido->codigo}");
                break;

            case 'entregado':
                if ($pedido->saldo > 0) {
                    throw ValidationException::withMessages(['estado' => 'No se puede entregar: el cliente todavía debe Bs '.number_format($pedido->saldo, 2, ',', '.').'. Registra el cobro primero.']);
                }
                $pedido->prendas()->update(['estado' => 'alquilada']);
                $extra['entregado_en'] = now();
                break;

            case 'devuelto':
                // Vuelven al catálogo con una salida más
                Prenda::whereIn('id', $pedido->prendas()->pluck('prendas.id'))->update(['estado' => 'disponible', 'salidas' => DB::raw('salidas + 1')]);
                $extra['devuelto_en'] = now();
                // Devolución atrasada: se cobra un recargo (porcentaje de Configuración) del total
                if ($pedido->esAlquiler() && $pedido->fecha_devolucion?->lt(now()->startOfDay())) {
                    $extra['recargo_atraso'] = round($pedido->monto_total * (float) config('folkcost.porcentaje_atraso'));
                    $dias = (int) $pedido->fecha_devolucion->diffInDays(now()->startOfDay());
                    $comentario = trim(($comentario ?? '').' Devolución atrasada '.$dias.' día(s): recargo del '.round(config('folkcost.porcentaje_atraso') * 100).' % = Bs '.number_format($extra['recargo_atraso'], 0, ',', '.').'.');
                }
                break;

            case 'cancelado':
                Prenda::whereIn('id', $pedido->prendas()->pluck('prendas.id'))->update(['estado' => 'disponible']);
                if ($anterior === 'en_confeccion') {
                    $this->moverInventario($pedido, 'entrada', $usuario, "Devolución por cancelación del pedido {$pedido->codigo}");
                }
                break;
        }

        $pedido->update(['estado' => $estado] + $extra);
        $pedido->historial()->create(['estado' => $estado, 'user_id' => $usuario->id, 'comentario' => $comentario]);
    }

    /**
     * Corrige un estado registrado por error (vuelve un paso atrás) y lo deja anotado en el historial.
     * Ej.: se marcó "Entregado" pero el grupo aún no recogió → vuelve a "Reservado".
     */
    public function corregirEstado(Pedido $pedido, User $usuario, string $motivo): Pedido
    {
        $destino = Pedido::CORRECCIONES[$pedido->tipo][$pedido->estado] ?? null;
        if (! $destino) {
            throw ValidationException::withMessages(['estado' => 'Este estado no se puede corregir. Solo se deshace "Entregado" o "Devuelto".']);
        }
        DB::transaction(function () use ($pedido, $usuario, $motivo, $destino) {
            $ids = $pedido->prendas()->pluck('prendas.id');
            $extra = [];
            if ($pedido->estado === 'entregado') {
                Prenda::whereIn('id', $ids)->update(['estado' => 'reservada']);
                $extra = ['entregado_en' => null, 'recibido_por' => null];
            } elseif ($pedido->estado === 'devuelto') {
                // Las prendas vuelven a estar con el grupo y se quita la salida que se había sumado
                Prenda::whereIn('id', $ids)->update(['estado' => 'alquilada', 'salidas' => DB::raw('CASE WHEN salidas > 0 THEN salidas - 1 ELSE 0 END')]);
                $extra = ['devuelto_en' => null, 'recargo_atraso' => 0];
            }
            $anterior = Pedido::NOMBRES_ESTADO[$pedido->estado];
            $pedido->update(['estado' => $destino] + $extra);
            $pedido->historial()->create(['estado' => $destino, 'user_id' => $usuario->id, 'comentario' => "Corrección: se deshizo \"{$anterior}\". Motivo: {$motivo}"]);
        });

        return $pedido;
    }

    /** Edita el registro de la entrega (fecha y hora real, quién recibió). */
    public function editarEntrega(Pedido $pedido, User $usuario, array $datos): Pedido
    {
        if (! in_array($pedido->estado, ['entregado', 'devuelto'], true)) {
            throw ValidationException::withMessages(['entregado_en' => 'Solo se edita la entrega de un pedido ya entregado.']);
        }
        $fecha = Carbon::parse($datos['entregado_en']);
        if ($fecha->isFuture()) {
            throw ValidationException::withMessages(['entregado_en' => 'La fecha de entrega no puede ser futura.']);
        }
        $reserva = $pedido->reservado_en?->copy()->timezone(config('folkcost.zona_horaria'));
        if ($reserva && $fecha->lt($reserva->copy()->startOfDay())) {
            throw ValidationException::withMessages(['entregado_en' => 'La entrega no puede ser antes de la reserva ('.$reserva->format('d/m/Y').').']);
        }
        if ($pedido->devuelto_en && $fecha->gt($pedido->devuelto_en)) {
            throw ValidationException::withMessages(['entregado_en' => 'La entrega no puede ser después de la devolución.']);
        }
        $pedido->update(['entregado_en' => $fecha, 'recibido_por' => trim($datos['recibido_por'])]);
        $pedido->historial()->create(['estado' => $pedido->estado, 'user_id' => $usuario->id,
            'comentario' => 'Registro de entrega editado: '.$fecha->timezone(config('folkcost.zona_horaria'))->format('d/m/Y H:i').', recibió '.$pedido->recibido_por.(! empty($datos['motivo']) ? ". Motivo: {$datos['motivo']}" : '')]);

        return $pedido;
    }

    /** Aparta las prendas de la salida y tallas pedidas (las saca del catálogo). */
    private function apartarPrendas(Pedido $pedido): void
    {
        $ids = [];
        foreach ($pedido->tallas as $talla => $n) {
            $prendas = Prenda::where('vestimenta_id', $pedido->vestimenta_id)->where('talla', $talla)
                ->disponiblesEnSalida($pedido->salida)->orderByDesc('salidas')->orderBy('id')
                ->lockForUpdate()->limit($n)->get();
            if ($prendas->count() < $n) {
                throw ValidationException::withMessages(['estado' => "Ya no hay suficientes prendas talla {$talla} de ".Prenda::nombreSalida($pedido->salida)." (hay {$prendas->count()}, se necesitan {$n})."]);
            }
            foreach ($prendas as $p) {
                $ids[$p->id] = ['salida' => $p->salidas + 1];
            }
        }
        Prenda::whereIn('id', array_keys($ids))->update(['estado' => 'reservada']);
        $pedido->prendas()->sync($ids);
    }

    public static function siguienteCodigo(Vestimenta $vestimenta): string
    {
        $prefijo = strtoupper(substr(\Illuminate\Support\Str::ascii($vestimenta->danza?->nombre ?? $vestimenta->nombre), 0, 3));
        $ultimo = Prenda::where('codigo', 'like', "$prefijo-%")->orderByDesc('codigo')->value('codigo');

        return sprintf('%s-%04d', $prefijo, $ultimo ? ((int) substr($ultimo, 4)) + 1 : 1);
    }

    /**
     * Registra un cobro. Si el flete está pendiente y con este cobro llega al adelanto mínimo, queda reservado.
     */
    public function registrarPago(Pedido $pedido, User $usuario, array $datos): Pago
    {
        if (in_array($pedido->estado, ['cancelado', 'devuelto'], true)) {
            throw ValidationException::withMessages(['monto' => 'No se pueden registrar cobros en un pedido '.($pedido->estado === 'cancelado' ? 'cancelado' : 'ya devuelto').'.']);
        }
        if ($datos['monto'] > $pedido->saldo + 0.001) {
            throw ValidationException::withMessages(['monto' => 'El cobro no puede ser mayor al saldo pendiente (Bs '.number_format($pedido->saldo, 2, ',', '.').').']);
        }
        $minimo = $pedido->adelanto_requerido;
        if ($pedido->estado === 'pendiente' && $pedido->total_pagado + $datos['monto'] < $minimo) {
            throw ValidationException::withMessages(['monto' => 'Para reservar, el adelanto debe ser el '.$this->pct().' % del total: al menos Bs '.number_format($minimo, 0, ',', '.').'.']);
        }

        $datos['tipo'] ??= $pedido->estado === 'pendiente' ? 'adelanto' : 'saldo';
        $reservar = $pedido->estado === 'pendiente';

        $pago = DB::transaction(function () use ($pedido, $usuario, $datos, $reservar) {
            $pago = $pedido->pagos()->create($datos + ['user_id' => $usuario->id]);
            $pedido->unsetRelation('pagos');
            if ($reservar) {
                $this->aplicarEstado($pedido, 'reservado', $usuario, 'Adelanto de Bs '.number_format($datos['monto'], 2, ',', '.').' registrado');
            }

            return $pago;
        });

        $pedido->load('cliente');
        Notificador::enviar($pedido->cliente, new PagoRegistrado($pedido, $pago));
        if ($reservar) {
            Notificador::enviar($pedido->cliente, new PedidoEstadoActualizado($pedido->load('vestimenta.danza'), $pedido->esAlquiler() ? 'Tu reserva está confirmada.' : 'Recibimos tu adelanto: tu pedido de confección está confirmado.'));
        }

        return $pago;
    }

    private function pct(): string
    {
        return rtrim(rtrim(number_format(config('folkcost.porcentaje_reserva') * 100, 1, ',', ''), '0'), ',');
    }

    /** Materiales totales que consume la confección (receta guardada × cantidad de prendas). */
    public function materialesNecesarios(Pedido $pedido): array
    {
        $total = [];
        foreach ($pedido->detalles as $d) {
            $total[$d->material_id] = round(($total[$d->material_id] ?? 0) + $d->cantidad * $pedido->cantidad, 2);
        }

        return $total;
    }

    private function moverInventario(Pedido $pedido, string $tipo, User $usuario, string $motivo): void
    {
        $pedido->loadMissing('detalles');
        $necesarios = $this->materialesNecesarios($pedido);
        $materiales = Material::whereIn('id', array_keys($necesarios))->lockForUpdate()->get()->keyBy('id');

        if ($tipo === 'salida') {
            $faltantes = [];
            foreach ($necesarios as $id => $cantidad) {
                if ($materiales[$id]->stock < $cantidad) {
                    $faltantes[] = "{$materiales[$id]->nombre}: hay {$materiales[$id]->stock}, se necesitan {$cantidad}";
                }
            }
            if ($faltantes) {
                throw ValidationException::withMessages(['estado' => 'Stock insuficiente para empezar la confección. '.implode('; ', $faltantes).'.']);
            }
        }

        foreach ($necesarios as $id => $cantidad) {
            $material = $materiales[$id];
            $material->stock = round($material->stock + ($tipo === 'salida' ? -$cantidad : $cantidad), 2);
            $material->save();

            MovimientoInventario::create([
                'material_id' => $id, 'user_id' => $usuario->id, 'pedido_id' => $pedido->id, 'tipo' => $tipo,
                'cantidad' => $cantidad, 'stock_resultante' => $material->stock, 'motivo' => $motivo,
            ]);
        }
    }
}
