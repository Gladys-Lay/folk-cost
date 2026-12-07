<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use App\Models\Cotizacion;
use App\Models\Pedido;
use App\Services\BancoDemo;
use App\Services\Recibos;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Página pública que se abre al escanear el QR de pago con cualquier lector genérico.
 * Muestra el mismo QR, el monto vigente (se calcula en el momento) y el detalle del pedido o de la cotización.
 * El enlace va firmado (código + vigencia), así que no se puede ver otro pedido cambiando la dirección.
 */
class PagoQrController extends Controller
{
    public function __invoke(Request $request, string $codigo): View
    {
        $vence = $this->vigenciaValida($request, $codigo);
        $datos = $vence ? $this->datos($codigo, $this->concepto($request)) : null;
        if (! $datos) {
            return $this->noValido();
        }

        $zona = config('folkcost.zona_horaria');
        $vencido = $vence->copy()->endOfDay()->isPast();
        $estado = $this->estado($datos, $vencido);
        $pagable = $estado[0] === 'pendiente' && $datos['monto'] > 0 && $codigo !== 'EJEMPLO';

        return view('pago', [
            'qr' => Recibos::qrPago($datos['importe'], $datos['motivo'], $codigo, $vence, $this->concepto($request)),
            'd' => $datos,
            'estado' => $estado,
            'vencido' => $vencido,
            'pagable' => $pagable,
            'confirmar' => $pagable && $request->query('paso') === 'confirmar',
            'trx' => preg_match('/^TRX-[0-9A-Z-]{6,30}$/', (string) $request->query('trx')) ? $request->query('trx') : null,
            'errorPago' => Str::limit((string) $request->query('error'), 200, ''),
            'base' => $this->base($request, $codigo),
            'negocio' => Configuracion::todos(),
            'consultado' => now($zona)->format('d/m/Y H:i'),
        ]);
    }

    /**
     * POST /pago/{codigo}/pagar — botón "Cancelar" del celular (pago simulado).
     * Hace de app del banco: el banco avisa al webhook del sistema y este registra el pago.
     */
    public function pagar(Request $request, string $codigo): RedirectResponse
    {
        $vence = $this->vigenciaValida($request, $codigo);
        $base = $this->base($request, $codigo);
        $datos = $vence && $codigo !== 'EJEMPLO' ? $this->datos($codigo, $this->concepto($request)) : null;
        if (! $datos) {
            return redirect($base);
        }
        if ($this->estado($datos, $vence->copy()->endOfDay()->isPast())[0] !== 'pendiente' || $datos['monto'] <= 0) {
            return redirect($base.'&error='.rawurlencode('Este QR ya no admite pagos.'));
        }

        $r = BancoDemo::pagar($codigo, $datos['monto']);

        return redirect($base.($r['ok'] ? '&trx='.rawurlencode((string) $r['transaccion']) : '&error='.rawurlencode($r['mensaje'])));
    }

    private function vigenciaValida(Request $request, string $codigo): ?Carbon
    {
        $v = (string) $request->query('v');
        $vence = preg_match('/^\d{8}$/', $v) ? Carbon::createFromFormat('!Ymd', $v, config('folkcost.zona_horaria')) : null;

        return $vence && hash_equals(Recibos::firmaPago($codigo, $v, $this->concepto($request)), (string) $request->query('f')) ? $vence : null;
    }

    private function concepto(Request $request): string
    {
        return in_array($c = (string) $request->query('c'), ['a', 's'], true) ? $c : '';
    }

    private function base(Request $request, string $codigo): string
    {
        $c = $this->concepto($request);

        return '/pago/'.rawurlencode($codigo).'?v='.$request->query('v').($c !== '' ? '&c='.$c : '').'&f='.$request->query('f');
    }

    private function datos(string $codigo, string $concepto = ''): ?array
    {
        return match (true) {
            $codigo === 'EJEMPLO' => $this->ejemplo(),
            str_starts_with($codigo, 'COT-') => $this->cotizacion($codigo),
            default => $this->pedido($codigo, $concepto),
        };
    }

    private function estado(array $datos, bool $vencido): array
    {
        return match (true) {
            $datos['pagado'] => ['pagado', 'Pagado'],
            $datos['en_revision'] => ['revision', 'Comprobante en revisión'],
            $vencido => ['vencido', 'QR vencido'],
            default => ['pendiente', 'Pendiente de pago'],
        };
    }

    private function pedido(string $codigo, string $concepto = ''): ?array
    {
        $p = Pedido::with(['cliente:id,name', 'vestimenta.danza', 'pagos'])->where('codigo', $codigo)->first();
        if (! $p) {
            return null;
        }
        // El QR se generó para el adelanto ('a') o para el saldo ('s'): si el adelanto ya se pagó, ese QR queda pagado
        $pendiente = $concepto === 'a' || ($concepto === '' && $p->estado === 'pendiente');
        $monto = $pendiente
            ? ($p->estado === 'pendiente' ? max(0, $p->adelanto_requerido - $p->total_pagado) : 0)
            : max(0, $p->saldo);

        return [
            'codigo' => $p->codigo,
            'motivo' => ($pendiente ? 'Adelanto ' : 'Saldo ').$p->codigo,
            'concepto' => $pendiente ? 'Adelanto de reserva ('.round(config('folkcost.porcentaje_reserva') * 100).' %)' : 'Saldo del pedido',
            'monto' => (float) $monto,
            'pagado' => $monto <= 0,
            'importe' => (float) ($monto > 0 ? $monto : ($pendiente ? $p->adelanto_requerido : $p->monto_total)),
            'en_revision' => $p->comprobante_estado === 'pendiente',
            'cliente' => self::nombreCorto($p->cliente?->name),
            'filas' => array_filter([
                'Servicio' => Pedido::TIPOS[$p->tipo] ?? $p->tipo,
                'Traje' => $p->vestimenta?->nombre,
                'Danza' => $p->vestimenta?->danza?->nombre,
                'Salida' => $p->esAlquiler() && $p->salida ? $p->salida.'.ª salida' : null,
                'Cantidad' => $p->cantidad ? $p->cantidad.' trajes' : null,
                'Grupo' => $p->nombre_grupo,
                'Evento' => $p->evento,
                'Entrega' => $p->fecha_entrega?->format('d/m/Y'),
                'Devolución' => $p->esAlquiler() ? $p->fecha_devolucion?->format('d/m/Y') : null,
                'Estado del pedido' => Pedido::NOMBRES_ESTADO[$p->estado] ?? $p->estado,
            ]),
            'montos' => [
                'Total del pedido' => (float) $p->monto_total,
                'Adelanto requerido' => (float) $p->adelanto_requerido,
                'Pagado hasta ahora' => (float) $p->total_pagado,
                'Saldo' => max(0, (float) $p->saldo),
            ],
        ];
    }

    private function cotizacion(string $codigo): ?array
    {
        $c = Cotizacion::with(['cliente:id,name', 'vestimenta.danza'])->where('codigo', $codigo)->first();
        if (! $c) {
            return null;
        }
        $pagado = (bool) $c->adelanto_en;

        return [
            'codigo' => $c->codigo,
            'motivo' => 'Adelanto '.$c->codigo,
            'concepto' => 'Adelanto para iniciar la confección',
            'monto' => (float) $c->adelanto_requerido,
            'pagado' => $pagado,
            'importe' => (float) $c->adelanto_requerido,
            'en_revision' => ! $pagado && $c->tiene_comprobante,
            'cliente' => self::nombreCorto($c->cliente?->name),
            'filas' => array_filter([
                'Servicio' => 'Confección',
                'Traje' => $c->vestimenta?->nombre,
                'Danza' => $c->vestimenta?->danza?->nombre,
                'Cantidad' => $c->cantidad ? $c->cantidad.' trajes' : null,
                'Grupo' => $c->nombre_grupo,
                'Evento' => $c->evento,
                'Fecha requerida' => $c->fecha_requerida?->format('d/m/Y'),
                'Estado' => Cotizacion::NOMBRES_ESTADO[$c->estado] ?? $c->estado,
            ]),
            'montos' => [
                'Total de la cotización' => (float) $c->monto_total,
                'Adelanto' => (float) $c->adelanto_requerido,
                'Pagado' => $pagado ? (float) $c->adelanto_monto : 0.0,
            ],
        ];
    }

    /** Vista previa del panel de Configuración: muestra cómo se verá la página con datos de ejemplo. */
    private function ejemplo(): array
    {
        return [
            'codigo' => 'EJEMPLO', 'motivo' => 'Adelanto', 'concepto' => 'Adelanto de reserva (ejemplo)',
            'monto' => 0.0, 'importe' => 0.0, 'pagado' => false, 'en_revision' => false, 'cliente' => null,
            'filas' => ['Servicio' => 'Alquiler', 'Traje' => 'Traje de ejemplo', 'Estado del pedido' => 'Vista previa'],
            'montos' => [],
        ];
    }

    private function noValido(): View
    {
        return view('pago', ['invalido' => true, 'negocio' => Configuracion::todos()]);
    }

    private static function nombreCorto(?string $nombre): ?string
    {
        $partes = explode(' ', trim($nombre ?? ''));
        if (($partes[0] ?? '') === '') {
            return null;
        }

        return $partes[0].(isset($partes[1]) ? ' '.Str::substr($partes[1], 0, 1).'.' : '');
    }
}
