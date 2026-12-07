<?php

namespace App\Services;

use App\Models\Configuracion;
use App\Models\Cotizacion;
use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Banco de demostración + webhook de pagos (SIMULACIÓN para el proyecto académico).
 *
 * Flujo, igual que con un banco real:
 *  1. El cliente escanea el QR y toca "Cancelar" en la página /pago/{codigo}  (hace de app del banco).
 *  2. El "banco" arma un aviso de pago (evento pago.completado) firmado con HMAC-SHA256 → pagar().
 *  3. El sistema lo recibe en su webhook → recibirWebhook(): valida la firma, evita duplicados
 *     (mismo id de transacción) y registra el pago: el pedido queda reservado / la cotización con adelanto.
 *
 * El webhook también está publicado en POST /api/webhooks/banco (cabecera X-Banco-Firma), por si se quiere
 * llamar desde Postman u otro servicio. Desde la página del QR se llama en el mismo proceso porque
 * "php artisan serve" atiende una petición a la vez y no podría llamarse a sí mismo por HTTP.
 * Cada aviso queda anotado en storage/logs/webhooks-banco.log.
 */
class BancoDemo
{
    public static function secreto(): string
    {
        return (string) (config('folkcost.webhook_secreto') ?: hash('sha256', 'webhook-banco|'.config('app.key')));
    }

    public static function firmar(string $cuerpo): string
    {
        return hash_hmac('sha256', $cuerpo, self::secreto());
    }

    /** Lo que haría el banco cuando el cliente confirma: arma el aviso de pago y lo envía al webhook. */
    public static function pagar(string $codigo, float $monto): array
    {
        $n = Configuracion::todos();
        $evento = [
            'id' => 'TRX-'.now(config('folkcost.zona_horaria'))->format('ymdHis').'-'.strtoupper(Str::random(4)),
            'tipo' => 'pago.completado',
            'banco' => $n['banco_nombre'] ?? 'Banco',
            'cuenta_destino' => $n['cuenta_numero'] ?? '',
            'codigo' => $codigo,
            'monto' => round($monto, 2),
            'moneda' => 'BOB',
            'pagado_en' => now()->toIso8601String(),
        ];
        $cuerpo = json_encode($evento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return self::recibirWebhook($cuerpo, self::firmar($cuerpo));
    }

    /**
     * WEBHOOK: lo que hace el sistema al recibir el aviso del banco.
     *
     * @return array{ok: bool, mensaje: string, transaccion: ?string, duplicado?: bool}
     */
    public static function recibirWebhook(string $cuerpo, ?string $firma): array
    {
        if (! $firma || ! hash_equals(self::firmar($cuerpo), $firma)) {
            return self::anotar(null, false, 'Firma inválida: el aviso no viene del banco.');
        }
        $e = json_decode($cuerpo, true);
        if (! is_array($e) || empty($e['id']) || empty($e['codigo']) || ! isset($e['monto'])) {
            return self::anotar(null, false, 'Aviso incompleto.');
        }
        if (($e['tipo'] ?? '') !== 'pago.completado') {
            return self::anotar($e, true, 'Evento ignorado: '.($e['tipo'] ?? '?'));
        }
        $referencia = 'Pago QR '.$e['id'];
        if (Pago::where('referencia', $referencia)->exists()) {
            return self::anotar($e, true, 'Aviso repetido: esta transacción ya estaba registrada.') + ['duplicado' => true];
        }

        try {
            $mensaje = DB::transaction(fn () => str_starts_with($e['codigo'], 'COT-')
                ? self::pagarCotizacion($e, $referencia)
                : self::pagarPedido($e, $referencia));
        } catch (ValidationException $ex) {
            return self::anotar($e, false, collect($ex->errors())->flatten()->first() ?? 'Pago rechazado.');
        } catch (Throwable $ex) {
            report($ex);

            return self::anotar($e, false, 'Error al registrar el pago: '.$ex->getMessage());
        }

        return self::anotar($e, true, $mensaje);
    }

    private static function pagarCotizacion(array $e, string $referencia): string
    {
        $c = Cotizacion::with('cliente')->where('codigo', $e['codigo'])->lockForUpdate()->first();
        if (! $c) {
            throw ValidationException::withMessages(['codigo' => 'La cotización no existe.']);
        }
        if ($c->adelanto_en) {
            throw ValidationException::withMessages(['codigo' => 'El adelanto de esta cotización ya estaba pagado.']);
        }
        if (! in_array($c->estado, ['enviada', 'aceptada'], true)) {
            throw ValidationException::withMessages(['codigo' => 'La cotización ya no admite pagos ('.$c->estado.').']);
        }
        $monto = (float) $c->adelanto_requerido;
        self::revisarMonto($e, $monto);

        if ($c->estado === 'enviada') {
            $c = app(CotizacionService::class)->responder($c, $c->cliente, true);   // al pagar, el cliente acepta
        }
        $pedido = $c->pedido()->firstOrFail();
        app(PedidoService::class)->registrarPago($pedido, $c->cliente, [
            'tipo' => 'adelanto', 'metodo' => 'qr', 'monto' => $monto,
            'fecha_pago' => now()->toDateString(), 'referencia' => $referencia,
        ]);
        $c->update(['adelanto_monto' => $monto, 'adelanto_en' => now()]);

        return "Adelanto de {$c->codigo} registrado; pedido {$pedido->codigo} confirmado.";
    }

    private static function pagarPedido(array $e, string $referencia): string
    {
        $p = Pedido::with('cliente')->where('codigo', $e['codigo'])->lockForUpdate()->first();
        if (! $p) {
            throw ValidationException::withMessages(['codigo' => 'El pedido no existe.']);
        }
        $pendiente = $p->estado === 'pendiente';
        $monto = $pendiente ? max(0, $p->adelanto_requerido - $p->total_pagado) : max(0, $p->saldo);
        if ($monto <= 0) {
            throw ValidationException::withMessages(['codigo' => 'El pedido no tiene montos por pagar.']);
        }
        self::revisarMonto($e, $monto);

        app(PedidoService::class)->registrarPago($p, $p->cliente, [
            'tipo' => $pendiente ? 'adelanto' : 'saldo', 'metodo' => 'qr', 'monto' => $monto,
            'fecha_pago' => now()->toDateString(), 'referencia' => $referencia,
        ]);
        if ($p->comprobante_estado === 'pendiente') {
            $p->update(['comprobante_estado' => 'aprobado', 'comprobante_revisado_en' => now()]);
        }

        return ($pendiente ? 'Adelanto' : 'Saldo')." de {$p->codigo} registrado.";
    }

    /** El banco debe avisar exactamente el monto que el sistema esperaba (el QR lleva el monto fijo). */
    private static function revisarMonto(array $e, float $esperado): void
    {
        if (abs((float) $e['monto'] - $esperado) > 0.009) {
            throw ValidationException::withMessages(['monto' => 'El monto pagado (Bs '.number_format((float) $e['monto'], 2, ',', '.').') no coincide con el esperado (Bs '.number_format($esperado, 2, ',', '.').').']);
        }
    }

    private static function anotar(?array $evento, bool $ok, string $mensaje): array
    {
        $linea = json_encode([
            'recibido' => now(config('folkcost.zona_horaria'))->format('Y-m-d H:i:s'),
            'resultado' => $ok ? 'aceptado' : 'rechazado',
            'mensaje' => $mensaje,
            'evento' => $evento,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        @file_put_contents(storage_path('logs/webhooks-banco.log'), $linea.PHP_EOL, FILE_APPEND | LOCK_EX);

        return ['ok' => $ok, 'mensaje' => $mensaje, 'transaccion' => $evento['id'] ?? null];
    }
}
