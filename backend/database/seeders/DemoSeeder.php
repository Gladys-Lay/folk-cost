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
 * Datos de ejemplo PEQUEÑOS para el panel: 5 clientes, 5 alquileres, 5 confecciones/cotizaciones y 5 consultas.
 * Cada caso pasa por los mismos servicios que usa el sistema, "viajando en el tiempo" a cada fecha,
 * así las prendas, cobros y estados quedan coherentes. No envía correos.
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

        // ---- 5 clientes (cliente@folkcost.test + cliente1..cliente4) ----
        $clientes = collect([
            ['María Quispe', '71234567'], ['Juan Mamani', '72345678'], ['Rosa Condori', '73456789'], ['Fraternidad Morenada Central', '76789012'],
        ])->map(fn ($c, $i) => User::firstOrCreate(['email' => 'cliente'.($i + 1).'@folkcost.test'],
            ['name' => $c[0], 'telefono' => $c[1], 'password' => 'Cliente12345', 'rol' => 'cliente', 'created_at' => now()->subDays(60 - $i * 10)]))
            ->push(User::where('email', 'cliente@folkcost.test')->first())->filter()->values();

        $vestimentas = Vestimenta::where('nombre', '!=', 'Traje de Diablada')->orderBy('id')->get();
        $paraConfeccion = $vestimentas->where('tipo', '!=', 'Niño')->values();
        $en = fn (int $dias, int $hora = 10) => Carbon::setTestNow($hoy->copy()->subDays($dias)->setTime($hora, mt_rand(0, 59)));
        $pagar = fn (Pedido $p, string $tipo, float $monto, string $metodo) => $servicio->registrarPago($p, $this->admin, ['tipo' => $tipo,
            'monto' => (int) ceil($monto), 'metodo' => $metodo, 'referencia' => $metodo === 'efectivo' ? null : (string) mt_rand(100000, 999999), 'fecha_pago' => now()->toDateString()]);
        $alquilar = function (int $k, int $dias, int $cantidad, ?string $evento) use ($servicio, $clientes, $vestimentas, $en) {
            $en($dias);
            $v = $vestimentas[$k % $vestimentas->count()];
            $datos = $this->armar($v, $cantidad);

            return $datos ? $servicio->registrar($clientes[$k % $clientes->count()], $v, $datos + ['evento' => $evento]) : null;
        };

        // ---- 5 alquileres, uno en cada etapa ----
        try {
            // 1) Devuelto: se alquiló, se entregó y ya volvió a la tienda
            if ($p = $alquilar(0, 25, 3, 'Gran Poder')) {
                $p->update(['reserva_confirmada_en' => now()]);
                $pagar($p, 'adelanto', $p->adelanto_requerido, 'qr');
                Carbon::setTestNow($p->fecha_entrega->copy()->setTime(9, 30));
                $pagar($p->refresh(), 'saldo', $p->saldo, 'efectivo');
                $servicio->cambiarEstado($p, 'entregado', $this->admin, null, $p->cliente->name, ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => 100]);
                Carbon::setTestNow($p->fecha_devolucion->copy()->setTime(18, 0));
                $servicio->cambiarEstado($p, 'devuelto', $this->admin);
            }
            // 2) Entregado: el cliente tiene los trajes ahora
            if ($p = $alquilar(1, 4, 2, 'Entrada universitaria UMSA')) {
                $p->update(['reserva_confirmada_en' => now()]);
                $pagar($p, 'adelanto', $p->adelanto_requerido, 'transferencia');
                Carbon::setTestNow($hoy->copy()->setTime(9, 0));
                $p->update(['fecha_entrega' => $hoy->toDateString(), 'fecha_devolucion' => $hoy->copy()->addDays(2)->toDateString()]);
                $pagar($p->refresh(), 'saldo', $p->saldo, 'efectivo');
                $servicio->cambiarEstado($p, 'entregado', $this->admin, null, $p->cliente->name, ['tipo_documento' => 'carnet_factura_agua', 'objetos_dejados' => 'Celular Samsung A15']);
            }
            // 3) Reservado: pagó el adelanto con QR y espera el día de recojo
            if ($p = $alquilar(2, 2, 4, 'Carnaval de Oruro')) {
                $p->update(['reserva_confirmada_en' => now()]);
                $pagar($p, 'adelanto', $p->adelanto_requerido, 'qr');
            }
            // 4) Pendiente: pidió hoy y todavía no paga el adelanto
            $alquilar(3, 0, 2, 'Fiesta patronal de Achocalla');
            // 5) Cancelado: nunca dejó adelanto
            if ($p = $alquilar(4, 12, 1, null)) {
                $en(9);
                $servicio->cambiarEstado($p, 'cancelado', $this->admin, 'No dejó adelanto');
            }
        } catch (ValidationException) {
            // Si no hubiera prendas suficientes, se omite ese caso
        }

        // ---- 5 confecciones / cotizaciones, una en cada etapa ----
        $pedir = function (int $k, int $dias, array $tallas, ?string $evento, ?string $nota = null) use ($cotizaciones, $clientes, $paraConfeccion, $en, $hoy) {
            $en($dias, 11);
            $v = $paraConfeccion[$k % $paraConfeccion->count()];

            return $cotizaciones->solicitar($clientes[($k + 3) % $clientes->count()], $v, ['tallas' => $tallas, 'evento' => $evento,
                'fecha_requerida' => $hoy->copy()->addDays($v->dias_confeccion + 20)->toDateString(), 'notas_cliente' => $nota]);
        };
        try {
            // 1) En confección: aceptó, pagó el adelanto y el taller ya trabaja
            $c = $pedir(0, 15, ['S' => 2, 'M' => 3, 'L' => 2], 'Gran Poder');
            $en(14, 15);
            $c = $cotizaciones->enviar($c, ['ajuste' => -5, 'mensaje_taller' => 'Precio especial por cantidad.']);
            $en(13, 10);
            $c = $cotizaciones->responder($c, $c->cliente, true);
            $p = $c->pedido;
            $p->update(['reserva_confirmada_en' => now()]);
            $pagar($p, 'adelanto', $p->adelanto_requerido, 'qr');
            $en(12, 9);
            $servicio->cambiarEstado($p, 'en_confeccion', $this->admin);

            // 2) Lista para entregar
            $c = $pedir(1, 30, ['M' => 2, 'L' => 2], 'Entrada de la UPEA');
            $en(29, 15);
            $c = $cotizaciones->enviar($c, ['ajuste' => 0, 'mensaje_taller' => 'Te esperamos para tomar medidas.']);
            $en(28, 10);
            $c = $cotizaciones->responder($c, $c->cliente, true);
            $p = $c->pedido;
            $p->update(['reserva_confirmada_en' => now()]);
            $pagar($p, 'adelanto', $p->adelanto_requerido, 'efectivo');
            $en(27, 9);
            $servicio->cambiarEstado($p, 'en_confeccion', $this->admin);
            $en(1, 17);
            $servicio->cambiarEstado($p, 'listo', $this->admin);

            // 3) Cotización enviada, esperando que el cliente responda
            $c = $pedir(2, 2, ['M' => 3, 'L' => 2], 'Fiesta patronal de Achocalla');
            $en(1, 11);
            $cotizaciones->enviar($c, ['ajuste' => -10, 'mensaje_taller' => 'Te hicimos un pequeño descuento por ser cliente frecuente.']);

            // 4) Solicitud nueva por revisar
            $pedir(3, 1, ['S' => 2, 'M' => 4, 'L' => 3, 'XL' => 1], 'Entrada universitaria UMSA', 'Queremos los colores de la fraternidad: guindo y dorado.');

            // 5) Rechazada por el cliente
            $c = $pedir(4, 20, ['M' => 2], 'Entrada folclórica escolar');
            $en(19, 15);
            $c = $cotizaciones->enviar($c, ['ajuste' => 0, 'mensaje_taller' => 'Precio de lista.']);
            $en(18, 10);
            $cotizaciones->responder($c, $c->cliente, false);
        } catch (ValidationException) {
            // Si faltara material para confeccionar, se omite ese caso
        }

        // ---- 5 consultas del formulario de contacto ----
        foreach ([
            ['Patricia Limachi', 'patricia@correo.com', '71122334', 'confeccion', 'Somos un bloque de 40 personas para el Gran Poder. ¿Cuánto tiempo tardan en confeccionar morenada?', 'nueva', 1],
            ['Jorge Apaza', 'jorge.apaza@correo.com', null, 'ninos', '¿Tienen trajes de caporal para niño de 6 años para la entrada del colegio?', 'nueva', 2],
            ['Lucía Quisbert', 'lucia.q@correo.com', '78899001', 'alquiler', '¿Puedo alquilar 3 trajes de saya para el sábado?', 'atendida', 6],
            ['Marco Flores', 'marco.flores@correo.com', '79900112', 'alquiler', '¿Hasta qué hora puedo devolver los trajes el domingo?', 'atendida', 9],
            ['Elena Vargas', 'elena.v@correo.com', null, 'confeccion', '¿Hacen tinkus a medida para 10 personas?', 'nueva', 3],
        ] as [$nombre, $email, $tel, $asunto, $mensaje, $estado, $dias]) {
            $t = $hoy->copy()->subDays($dias)->setTime(mt_rand(9, 20), mt_rand(0, 59));
            Consulta::create(['nombre' => $nombre, 'email' => $email, 'telefono' => $tel, 'asunto' => $asunto, 'mensaje' => $mensaje, 'estado' => $estado,
                'respuesta' => $estado === 'atendida' ? 'Le escribimos por WhatsApp con la disponibilidad.' : null,
                'atendida_en' => $estado === 'atendida' ? $t->copy()->addHours(3) : null, 'created_at' => $t, 'updated_at' => $t]);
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
}
