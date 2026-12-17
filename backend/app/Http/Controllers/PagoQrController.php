<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use App\Models\Cotizacion;
use App\Models\EnlacePago;
use App\Models\Pedido;
use App\Services\BancoDemo;
use App\Services\Recibos;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Página pública que se abre al escanear el QR de pago con cualquier lector genérico.
 * Muestra el mismo QR y el monto vigente (se calcula en el momento). Por privacidad la dirección solo lleva
 * un token aleatorio y la página NO muestra el código completo, el nombre del cliente, el grupo, el evento ni fechas.
 */
class PagoQrController extends Controller
{
    /** GET /pago/{token} — página que abre el celular al escanear el QR (solo el token, sin datos del pedido). */
    public function __invoke(Request $request, string $token): View|Response
    {
        $enlace = $this->enlace($token);
        $datos = $enlace ? $this->datos($enlace->codigo, $enlace->concepto) : null;
        if (! $datos) {
            return $this->noValido();
        }

        $zona = config('folkcost.zona_horaria');
        $vence = Carbon::parse($enlace->vence->format('Y-m-d'), $zona);
        $vencido = $vence->copy()->endOfDay()->isPast();
        $estado = $this->estado($datos, $vencido);
        $pendiente = $estado[0] === 'pendiente' && $datos['monto'] > 0 && $enlace->codigo !== 'EJEMPLO';
        $pagable = $pendiente && config('folkcost.banco_demo');

        return view('pago', [
            'qr' => Recibos::qrPago($datos['importe'], $datos['motivo'], $enlace->codigo, $vence, $enlace->concepto),
            'd' => $datos,
            'estado' => $estado,
            'vencido' => $vencido,
            'pagable' => $pagable,
            'subirComprobante' => $pendiente && ! config('folkcost.banco_demo'),
            'confirmar' => $pagable && $request->query('paso') === 'confirmar',
            'trx' => preg_match('/^TRX-[0-9A-Z-]{6,30}$/', (string) $request->query('trx')) ? $request->query('trx') : null,
            'errorPago' => Str::limit((string) $request->query('error'), 200, ''),
            'base' => '/pago/'.$enlace->token,
            'negocio' => Configuracion::todos(),
            'consultado' => now($zona)->format('d/m/Y H:i'),
        ]);
    }

    /** POST /pago/{token}/pagar — botón "Cancelar" del celular (pago simulado). */
    public function pagar(Request $request, string $token): RedirectResponse
    {
        $enlace = $this->enlace($token);
        $base = '/pago/'.$token;
        if (! config('folkcost.banco_demo')) {
            return redirect($base.'?error='.rawurlencode('El pago simulado está desactivado: paga desde la app de tu banco y sube el comprobante en tu cuenta.'));
        }
        $datos = $enlace && $enlace->codigo !== 'EJEMPLO' ? $this->datos($enlace->codigo, $enlace->concepto) : null;
        if (! $datos) {
            return redirect($base);
        }
        $vence = Carbon::parse($enlace->vence->format('Y-m-d'), config('folkcost.zona_horaria'));
        if ($this->estado($datos, $vence->copy()->endOfDay()->isPast())[0] !== 'pendiente' || $datos['monto'] <= 0) {
            return redirect($base.'?error='.rawurlencode('Este QR ya no admite pagos.'));
        }

        $r = BancoDemo::pagar($enlace->codigo, $datos['monto']);

        return redirect($base.($r['ok'] ? '?trx='.rawurlencode((string) $r['transaccion']) : '?error='.rawurlencode($r['mensaje'])));
    }

    private function enlace(string $token): ?EnlacePago
    {
        return preg_match('/^[A-Za-z0-9]{12}$/', $token) ? EnlacePago::where('token', $token)->first() : null;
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
            'codigo' => self::referencia($p->codigo),
            'motivo' => ($pendiente ? 'Adelanto ' : 'Saldo ').self::referencia($p->codigo),
            'concepto' => $pendiente ? ($p->esAlquiler() ? 'Adelanto de reserva' : 'Adelanto de confección').' ('.round($p->porcentajeAdelanto() * 100).' %)' : 'Saldo del pedido',
            'monto' => (float) $monto,
            'pagado' => $monto <= 0,
            'importe' => (float) ($monto > 0 ? $monto : ($pendiente ? $p->adelanto_requerido : $p->monto_total)),
            'en_revision' => $p->comprobante_estado === 'pendiente',
            'cliente' => null,
            'filas' => array_filter([
                'Servicio' => Pedido::TIPOS[$p->tipo] ?? $p->tipo,
                'Traje' => $p->vestimenta?->nombre,
                'Estado' => Pedido::NOMBRES_ESTADO[$p->estado] ?? $p->estado,
            ]),
            'montos' => [],
        ];
    }

    private function cotizacion(string $codigo): ?array
    {
        $c = Cotizacion::with(['cliente:id,name', 'vestimenta.danza'])->where('codigo', $codigo)->first();
        if (! $c) {
            return null;
        }
        $pagado = (bool) $c->adelanto_en;
        $revision = ! $pagado && $c->adelanto_enviado_en;

        return [
            'codigo' => self::referencia($c->codigo),
            'motivo' => 'Adelanto '.self::referencia($c->codigo),
            'concepto' => 'Adelanto para iniciar la confección ('.round(config('folkcost.porcentaje_adelanto_confeccion') * 100).' %)',
            'monto' => (float) $c->adelanto_requerido,
            'pagado' => $pagado,
            'importe' => (float) $c->adelanto_requerido,
            'en_revision' => (bool) $revision,
            'cliente' => null,
            'filas' => array_filter([
                'Servicio' => 'Confección',
                'Traje' => $c->vestimenta?->nombre,
                'Estado' => $pagado ? 'Adelanto aceptado' : ($revision ? 'Adelanto en revisión' : (Cotizacion::NOMBRES_ESTADO[$c->estado] ?? $c->estado)),
            ]),
            'montos' => [],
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

    /** Enlace inexistente o mal escrito: la misma página de «QR no válido», con el código HTTP 404 (No encontrado). */
    private function noValido(): Response
    {
        return response()->view('pago', ['invalido' => true, 'negocio' => Configuracion::todos()], 404);
    }

    /** Referencia enmascarada: «ALQ-2026-0009» → «Ref. ••••0009» (el cliente la reconoce, un extraño no sabe de qué pedido es). */
    private static function referencia(string $codigo): string
    {
        return $codigo === 'EJEMPLO' ? 'EJEMPLO' : 'Ref. ••••'.substr(preg_replace('/\D/', '', $codigo), -4);
    }
}
