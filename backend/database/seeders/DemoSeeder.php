<?php

namespace Database\Seeders;

use App\Models\Consulta;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\Pedido;
use App\Models\Prenda;
use App\Models\User;
use App\Models\Vestimenta;
use App\Services\CotizacionService;
use App\Services\PedidoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Alquileres, cotizaciones y confecciones de ejemplo de los últimos meses para el dashboard y los reportes.
 * Cada uno pasa por los mismos servicios que usa el sistema (reserva, cotización, confección, entrega, devolución),
 * "viajando en el tiempo" a cada fecha, así las prendas, salidas y cobros quedan coherentes. No envía correos.
 */
class DemoSeeder extends Seeder
{
    private User $admin;

    public function run(PedidoService $servicio, CotizacionService $cotizaciones): void
    {
        if (Pedido::exists()) {
            return;
        }

        Notification::fake();
        mt_srand(2026);
        $hoy = now()->startOfDay();
        $this->admin = User::where('rol', 'admin')->first();

        $personas = collect([
            ['María Quispe', '71234567'], ['Juan Mamani', '72345678'], ['Rosa Condori', '73456789'],
            ['Luis Choque', '74567890'], ['Carmen Huanca', '75678901'], ['Ana Ticona', '68901234'],
        ]);
        $fraternidades = collect([
            ['Fraternidad Morenada Central', '76789012', 'Gran Poder'],
            ['Fraternidad Caporales San Simón', '77890123', 'Entrada universitaria UMSA'],
            ['Centro Cultural Diablada Oruro', '69012345', 'Carnaval de Oruro'],
        ]);
        $crear = fn ($c, $i) => User::firstOrCreate(['email' => 'cliente'.($i + 1).'@folkcost.test'],
            ['name' => $c[0], 'telefono' => $c[1], 'password' => 'Cliente12345', 'rol' => 'cliente', 'created_at' => now()->subDays(140 - $i * 11)]);
        $pequenos = $personas->map($crear)->push(User::where('email', 'cliente@folkcost.test')->first());
        $grandes = $fraternidades->map(fn ($c, $i) => $crear($c, $i + 6));
        $eventos = ['Gran Poder', 'Entrada universitaria UMSA', 'Entrada de la UPEA', 'Carnaval de Oruro', 'Fiesta patronal de Achocalla', 'Entrada folclórica escolar'];

        // Inicio de temporada: el taller compra materiales para las confecciones
        foreach (Material::all() as $m) {
            $m->update(['stock' => $m->stock + 2000]);
            MovimientoInventario::create(['material_id' => $m->id, 'user_id' => $this->admin->id, 'tipo' => 'entrada',
                'cantidad' => 2000, 'stock_resultante' => $m->stock, 'motivo' => 'Compra de inicio de temporada']);
        }

        $vestimentas = Vestimenta::with('danza')->where('nombre', '!=', 'Traje de Diablada')->get();
        $paraConfeccion = $vestimentas->where('tipo', '!=', 'Niño')->values();
        $fechas = collect(range(1, 64))->map(fn () => now()->subDays(mt_rand(0, 110))->setTime(mt_rand(8, 19), mt_rand(0, 59)))->sort()->values();

        foreach ($fechas as $n => $fecha) {
            $grande = $n % 3 === 0;
            $cliente = $grande ? $grandes[mt_rand(0, $grandes->count() - 1)] : $pequenos[mt_rand(0, $pequenos->count() - 1)];
            $evento = $grande ? $fraternidades->firstWhere(0, $cliente->name)[2] ?? $eventos[0] : (mt_rand(0, 1) ? $eventos[mt_rand(0, 5)] : null);
            Carbon::setTestNow($fecha);

            try {
                // Las fraternidades suelen pedir confección; el resto alquila lo disponible
                if ($grande && mt_rand(0, 9) < 6) {
                    $this->confeccion($cotizaciones, $servicio, $cliente, $paraConfeccion[mt_rand(0, $paraConfeccion->count() - 1)], mt_rand(24, 40), $evento, $hoy, $n);
                } else {
                    // Un grupo grande alquila un traje que tenga al menos 24 prendas en una misma salida
                    $opciones = $grande ? $vestimentas->filter(fn ($v) => collect([1, 2, 3])->max(fn ($s) => array_sum(PedidoService::disponiblesPorTalla($v, $s))) >= 24)->values() : $vestimentas;
                    if ($opciones->isEmpty()) {
                        continue;
                    }
                    $vestimenta = $opciones[mt_rand(0, $opciones->count() - 1)];
                    if ($datos = $this->armar($vestimenta, $grande ? mt_rand(24, 40) : mt_rand(1, 5))) {
                        $pedido = $servicio->registrar($cliente, $vestimenta, $datos + ['evento' => $evento, 'nombre_grupo' => $grande ? $cliente->name : null]);
                        $this->avanzar($servicio, $pedido, $hoy, $n);
                    }
                }
            } catch (ValidationException) {
                // Si en ese momento no había prendas o stock suficiente, se omite
            }
        }

        // Una solicitud de confección por revisar y una cotización esperando respuesta
        Carbon::setTestNow($hoy->copy()->subDay()->setTime(16, 20));
        $cotizaciones->solicitar($grandes[1], $paraConfeccion[0], ['tallas' => ['S' => 6, 'M' => 12, 'L' => 10, 'XL' => 4],
            'nombre_grupo' => 'Fraternidad Caporales San Simón', 'evento' => 'Entrada universitaria UMSA',
            'fecha_requerida' => $hoy->copy()->addDays(40)->toDateString(), 'notas_cliente' => 'Queremos los colores de la fraternidad: guindo y dorado.']);
        Carbon::setTestNow($hoy->copy()->subDays(2)->setTime(10, 5));
        $c = $cotizaciones->solicitar($pequenos[0], $paraConfeccion[2], ['tallas' => ['M' => 3, 'L' => 2],
            'evento' => 'Fiesta patronal de Achocalla', 'fecha_requerida' => $hoy->copy()->addDays(30)->toDateString()]);
        Carbon::setTestNow($hoy->copy()->subDay()->setTime(11, 0));
        $cotizaciones->enviar($c, ['ajuste' => -10, 'mensaje_taller' => 'Te hicimos un pequeño descuento por ser cliente frecuente.']);

        // Consultas desde el formulario de contacto
        foreach ([
            ['Patricia Limachi', 'patricia@correo.com', '71122334', 'confeccion', 'Somos un bloque de 40 personas para el Gran Poder. ¿Cuánto tiempo tardan en confeccionar morenada?', 'nueva', 1],
            ['Jorge Apaza', 'jorge.apaza@correo.com', null, 'ninos', '¿Tienen trajes de caporal para niño de 6 años para la entrada del colegio?', 'nueva', 2],
            ['Lucía Quisbert', 'lucia.q@correo.com', '78899001', 'alquiler', '¿Puedo alquilar 3 trajes de saya para el sábado?', 'atendida', 6],
        ] as [$nombre, $email, $tel, $asunto, $mensaje, $estado, $dias]) {
            $t = $hoy->copy()->subDays($dias)->setTime(mt_rand(9, 20), mt_rand(0, 59));
            Consulta::create(['nombre' => $nombre, 'email' => $email, 'telefono' => $tel, 'asunto' => $asunto, 'mensaje' => $mensaje, 'estado' => $estado,
                'respuesta' => $estado === 'atendida' ? 'Le escribimos por WhatsApp con la disponibilidad.' : null,
                'atendida_en' => $estado === 'atendida' ? $t->copy()->addHours(3) : null, 'created_at' => $t, 'updated_at' => $t]);
        }

        // Solicitudes de alquiler de hoy que todavía esperan su adelanto
        foreach ([[$pequenos[1], 3], [$pequenos[3], 2], [$grandes[0], 26]] as $k => [$cliente, $cantidad]) {
            Carbon::setTestNow($hoy->copy()->setTime(9 + $k, 15));
            $v = $vestimentas[$k + 1];
            if ($datos = $this->armar($v, $cantidad)) {
                try {
                    $servicio->registrar($cliente, $v, $datos);
                } catch (ValidationException) {
                }
            }
        }

        // La Diablada queda toda reservada: no aparece en el catálogo hasta que la devuelvan
        $diablada = Vestimenta::where('nombre', 'Traje de Diablada')->first();
        $cliente = $grandes[2];
        foreach ([1, 2, 3] as $salida) {
            $tallas = PedidoService::disponiblesPorTalla($diablada, $salida);
            if (! $tallas) {
                continue;
            }
            Carbon::setTestNow($hoy->copy()->subDays(3)->setTime(10, 0));
            $p = $servicio->registrar($cliente, $diablada, ['salida' => $salida, 'tallas' => $tallas, 'evento' => 'Carnaval de Oruro',
                'fecha_entrega' => $hoy->copy()->addDays(6)->toDateString(), 'fecha_devolucion' => $hoy->copy()->addDays(8)->toDateString()]);
            Carbon::setTestNow($hoy->copy()->subDays(2)->setTime(11, 0));
            $p->update(['reserva_confirmada_en' => now()]);
            $servicio->registrarPago($p, $this->admin, ['monto' => (int) $p->adelanto_requerido, 'metodo' => 'qr', 'referencia' => (string) mt_rand(100000, 999999), 'fecha_pago' => now()->toDateString()]);
        }

        Carbon::setTestNow();
    }

    /** Datos de un alquiler: la salida con más prendas disponibles y las tallas que haya. */
    private function armar(Vestimenta $v, int $cantidad): ?array
    {
        $mejor = collect([1, 2, 3])->mapWithKeys(fn ($s) => [$s => PedidoService::disponiblesPorTalla($v, $s)])->sortByDesc(fn ($t) => array_sum($t));
        $salida = $mejor->keys()->first();
        $hay = $mejor->first();
        if (! $hay) {
            return null;
        }
        $faltan = min($cantidad, array_sum($hay));
        $tallas = [];
        foreach ($hay as $t => $n) {
            if (($tomar = min($n, $faltan)) > 0) {
                $tallas[$t] = $tomar;
                $faltan -= $tomar;
            }
        }
        $entrega = now()->addDays(mt_rand(3, 12));

        return ['salida' => $salida, 'tallas' => $tallas, 'fecha_entrega' => $entrega->toDateString(),
            'fecha_devolucion' => $entrega->copy()->addDays(mt_rand(1, 3))->toDateString()];
    }

    /** Cotización → enviada → aceptada → pedido de confección con sus etapas (solo las que ya ocurrieron). */
    private function confeccion(CotizacionService $cs, PedidoService $s, User $cliente, Vestimenta $v, int $cantidad, ?string $evento, Carbon $hoy, int $n): void
    {
        $base = ['S' => 0.2, 'M' => 0.35, 'L' => 0.3, 'XL' => 0.15];
        $tallas = array_map(fn ($f) => (int) round($cantidad * $f), $base);
        $cot = $cs->solicitar($cliente, $v, ['tallas' => $tallas, 'nombre_grupo' => $cliente->name, 'evento' => $evento,
            'fecha_requerida' => now()->addDays($v->dias_confeccion + mt_rand(8, 20))->toDateString()]);

        $ir = function (Carbon $m) use ($hoy) {
            if ($m->copy()->startOfDay()->gt($hoy)) {
                return false;
            }
            Carbon::setTestNow($m);

            return true;
        };
        if (! $ir($cot->created_at->copy()->addHours(mt_rand(3, 30)))) {
            return;
        }
        $cot = $cs->enviar($cot, ['ajuste' => [0, 0, -5, -10][mt_rand(0, 3)], 'mensaje_taller' => 'Precio especial por cantidad.']);
        if (! $ir($cot->enviada_en->copy()->addHours(mt_rand(5, 48)))) {
            return;
        }
        if ($n % 10 === 6) {
            $cs->responder($cot, $cliente, false);

            return;
        }
        $cot = $cs->responder($cot, $cliente, true);
        $this->avanzar($s, $cot->pedido, $hoy, $n);
    }

    /** Lleva el flete por sus etapas, solo las que ya ocurrieron (fecha <= hoy). */
    private function avanzar(PedidoService $s, Pedido $p, Carbon $hoy, int $n): void
    {
        $metodos = ['efectivo', 'efectivo', 'transferencia', 'qr'];
        $ir = function (Carbon $momento) use ($hoy): bool {
            if ($momento->copy()->startOfDay()->gt($hoy)) {
                return false;
            }
            Carbon::setTestNow($momento);

            return true;
        };
        $cobrar = fn (float $monto, string $tipo) => $s->registrarPago($p, $this->admin, ['tipo' => $tipo, 'monto' => (int) ceil($monto),
            'metodo' => $m = $metodos[mt_rand(0, 3)], 'referencia' => $m === 'efectivo' ? null : (string) mt_rand(100000, 999999), 'fecha_pago' => now()->toDateString()]);

        // Algunas solicitudes nunca dejan adelanto y se cancelan
        if ($n % 11 === 5) {
            if ($ir($p->created_at->copy()->addDays(3))) {
                $s->cambiarEstado($p, 'cancelado', $this->admin, 'No dejó adelanto');
            }

            return;
        }

        // Adelanto: el 30 % (mínimo) o un poco más; el cliente confirma la reserva con su código antes de pagar
        if (! $ir($p->created_at->copy()->addDays(mt_rand(0, 2))->setTime(mt_rand(9, 18), 0))) {
            return;
        }
        $p->update(['reserva_confirmada_en' => now()]);
        $adelanto = mt_rand(0, 2) === 0 ? $p->adelanto_requerido : max($p->adelanto_requerido, ceil($p->monto_total * [0.3, 0.4, 0.5][mt_rand(0, 2)]));
        $cobrar((float) min($adelanto, $p->monto_total), 'adelanto');

        if (! $p->esAlquiler()) {
            if (! $ir($p->reservado_en->copy()->addDay())) {
                return;
            }
            $s->cambiarEstado($p, 'en_confeccion', $this->admin);
            // Un par de confecciones se atrasan
            if ($n % 9 === 0 || ! $ir($p->fecha_entrega->copy()->subDay()->setTime(17, 0))) {
                return;
            }
            $s->cambiarEstado($p, 'listo', $this->admin);
        }

        if (! $ir($p->fecha_entrega->copy()->setTime(9, 30))) {
            return;
        }
        $p->refresh();
        if ($p->saldo > 0) {
            $cobrar($p->saldo, 'saldo');
        }
        $s->cambiarEstado($p, 'entregado', $this->admin, null, $p->cliente->name);
        if (! $p->esAlquiler()) {
            return;
        }

        // Unas pocas devoluciones atrasadas
        if ($n % 7 === 3 || ! $ir($p->fecha_devolucion->copy()->setTime(18, 0))) {
            return;
        }
        $s->cambiarEstado($p, 'devuelto', $this->admin);
    }
}
