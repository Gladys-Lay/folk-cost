<?php

namespace Database\Seeders;

use App\Models\Pedido;
use App\Models\User;
use App\Models\Vestimenta;
use App\Services\PedidoService;
use App\Support\ReglasGarantia;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * 4 alquileres de ejemplo para ver el módulo de garantías en el panel:
 *  1) Grupo grande entregado: carnet del encargado + factura + efectivo por prenda (en custodia).
 *  2) Grupo pequeño entregado: carnet + factura de gas (en custodia).
 *  3) Entregado sin documento: deja un celular y efectivo (en custodia, devolución atrasada).
 *  4) Devuelto: la garantía ya se le devolvió al cliente.
 * Se marcan con «[demo garantías]» en la nota del taller para no repetirlos.
 */
class GarantiasDemoSeeder extends Seeder
{
    public const MARCA = '[demo garantías]';

    public function run(PedidoService $servicio): void
    {
        $admin = User::where('rol', 'admin')->orderBy('id')->first();
        $clientes = User::where('rol', 'cliente')->where('email', 'like', '%@folkcost.test')->orderBy('id')->get();
        if (! $admin || $clientes->isEmpty() || Pedido::where('notas_taller', 'like', '%'.self::MARCA.'%')->exists()) {
            return;
        }

        Notification::fake();
        $hoy = now()->startOfDay();
        $vestimentas = Vestimenta::where('activo', true)->orderBy('id')->get();
        $casos = [
            ['cantidad' => 30, 'evento' => 'Gran Poder · bloque Morenada Central', 'dias' => 1, 'devolver_en' => 3,
                'garantia' => fn ($p) => ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => ReglasGarantia::efectivoMinimo($p->cantidad),
                    'observaciones' => 'Deja el encargado del bloque']],
            ['cantidad' => 3, 'evento' => 'Entrada folklórica de colegio', 'dias' => 2, 'devolver_en' => 2,
                'garantia' => fn ($p) => ['tipo_documento' => 'carnet_factura_gas']],
            ['cantidad' => 2, 'evento' => 'Fiesta patronal de Achocalla', 'dias' => 6, 'devolver_en' => -2,
                'garantia' => fn ($p) => ['tipo_documento' => 'ninguno', 'objetos_dejados' => 'Celular Xiaomi Redmi Note 12', 'monto_efectivo' => 150,
                    'observaciones' => 'No trajo carnet; deja celular y efectivo']],
            ['cantidad' => 4, 'evento' => 'Carnaval paceño (Jisk’a Anata)', 'dias' => 9, 'devolver_en' => -6, 'devolver' => true,
                'garantia' => fn ($p) => ['tipo_documento' => 'carnet_factura_agua', 'objetos_dejados' => 'Reloj Casio']],
        ];

        foreach ($casos as $i => $caso) {
            try {
                $this->crear($servicio, $admin, $clientes[$i % $clientes->count()], $vestimentas, $caso, $hoy, $i);
            } catch (ValidationException) {
                // sin prendas suficientes para ese caso: se omite
            } finally {
                Carbon::setTestNow();
            }
        }
    }

    private function crear(PedidoService $servicio, User $admin, User $cliente, $vestimentas, array $caso, Carbon $hoy, int $i): void
    {
        // Traje y salida con prendas suficientes (para el grupo grande puede bajar a lo que haya, mínimo 24)
        $elegido = null;
        foreach ($vestimentas->shuffle(crc32('garantia'.$i)) as $v) {
            foreach ([1, 2, 3] as $s) {
                $hay = PedidoService::disponiblesPorTalla($v, $s);
                $total = array_sum($hay);
                $minimo = $caso['cantidad'] >= 24 ? (int) config('folkcost.grupo_grande_desde') : $caso['cantidad'];
                if ($total >= $minimo && (! $elegido || $total > $elegido[2])) {
                    $elegido = [$v, $s, $total, $hay];
                }
            }
            if ($elegido && $elegido[2] >= $caso['cantidad']) {
                break;
            }
        }
        if (! $elegido) {
            return;
        }
        [$v, $salida, , $hay] = $elegido;
        $faltan = $caso['cantidad'];
        $tallas = [];
        foreach ($hay as $t => $n) {
            if (($tomar = min($n, $faltan)) > 0) {
                $tallas[$t] = $tomar;
                $faltan -= $tomar;
            }
        }

        $entrega = $hoy->copy()->subDays($caso['dias']);
        Carbon::setTestNow($entrega->copy()->subDays(3)->setTime(10, 15));
        $p = $servicio->registrar($cliente, $v, [
            'salida' => $salida, 'tallas' => $tallas, 'evento' => $caso['evento'],
            'fecha_entrega' => now()->addDays(3)->toDateString(), 'fecha_devolucion' => now()->addDays(3 + 3)->toDateString(),
        ]);
        $p->update(['reserva_confirmada_en' => now(), 'notas_taller' => self::MARCA]);
        $servicio->registrarPago($p, $admin, ['tipo' => 'adelanto', 'metodo' => 'qr', 'monto' => (int) $p->adelanto_requerido, 'fecha_pago' => now()->toDateString(), 'referencia' => 'Pago QR']);

        Carbon::setTestNow($entrega->copy()->setTime(9, 30));
        $p->refresh()->update(['fecha_entrega' => $entrega->toDateString(), 'fecha_devolucion' => $hoy->copy()->addDays($caso['devolver_en'])->toDateString()]);
        $servicio->registrarPago($p->refresh(), $admin, ['tipo' => 'saldo', 'metodo' => 'efectivo', 'monto' => (int) ceil($p->saldo), 'fecha_pago' => now()->toDateString()]);
        $servicio->cambiarEstado($p->refresh(), 'entregado', $admin, null, $cliente->name, ($caso['garantia'])($p));

        if (! empty($caso['devolver'])) {
            Carbon::setTestNow($hoy->copy()->addDays($caso['devolver_en'])->setTime(17, 40));
            $servicio->cambiarEstado($p->refresh(), 'devuelto', $admin, 'Trajes completos y limpios');
        }
    }
}
