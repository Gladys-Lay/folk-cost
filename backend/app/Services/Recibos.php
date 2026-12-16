<?php

namespace App\Services;

use App\Models\Configuracion;
use App\Models\Cotizacion;
use App\Models\Pedido;
use App\Support\CodigoQr;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Recibo imprimible de un pedido y verificación por código QR.
 * El QR del recibo lleva un enlace firmado: cualquiera que lo escanee ve si el recibo es auténtico
 * (la firma usa la clave secreta de la aplicación, así que no se puede falsificar cambiando el código).
 */
class Recibos
{
    public static function firma(Pedido $pedido): string
    {
        return substr(hash_hmac('sha256', $pedido->codigo.'|'.$pedido->id, (string) config('app.key')), 0, 16);
    }

    public static function enlaceVerificacion(Pedido $pedido): string
    {
        return rtrim(config('folkcost.frontend_url'), '/').'/verificar/'.$pedido->codigo.'?f='.self::firma($pedido);
    }

    /** Datos para pagar el adelanto por QR: el QR lo genera el sistema con la cuenta del negocio y el monto exacto. */
    public static function datosPago(Pedido $pedido): array
    {
        $negocio = Configuracion::todos();
        $monto = $pedido->estado === 'pendiente' ? max(0, $pedido->adelanto_requerido - $pedido->total_pagado) : $pedido->saldo;

        return [
            'porcentaje' => $pedido->porcentajeAdelanto(),
            'adelanto' => $pedido->adelanto_requerido,
            'monto_a_pagar' => $monto,
            'qr_url' => null,
            'titular' => $negocio['titular_qr'] ?: $negocio['nombre_negocio'],
            'qr' => self::qrPago($monto, ($pedido->estado === 'pendiente' ? 'Adelanto ' : 'Saldo ').$pedido->codigo, $pedido->codigo, null, $pedido->estado === 'pendiente' ? 'a' : 's'),
        ];
    }

    /**
     * QR de pago generado por el sistema. El QR lleva un ENLACE con un token aleatorio (/pago/{token}):
     * al escanearlo se abre la página de pago con el monto vigente, sin el código del pedido ni datos del cliente.
     * Los datos de la cuenta son ficticios (demostración). $codigo = código del pedido o de la cotización ('EJEMPLO' en la vista previa).
     */
    public static function qrPago(float $monto, string $motivo, string $codigo = 'EJEMPLO', ?CarbonInterface $vence = null, string $concepto = ''): array
    {
        $n = Configuracion::todos();
        $vence ??= now(config('folkcost.zona_horaria'))->addDays(2);
        $vigencia = $vence->format('d/m/Y');
        $banco = $n['banco_nombre'] ?? 'Banco';
        $cuenta = $n['cuenta_numero'] ?? '';
        $titular = $n['titular_qr'] ?: $n['nombre_negocio'];
        $montoTexto = number_format($monto, 2, '.', '');
        $enlace = self::enlacePago($codigo, $vence, $concepto);
        static $logo = null;
        $logo ??= is_file($archivo = resource_path('qr/mascara-diablada.webp'))
            ? 'data:image/webp;base64,'.base64_encode(file_get_contents($archivo)) : null;

        return [
            // QR con el diseño de Folk Cost (estrellas, ojos en hoja y la máscara de diablada al centro)
            'imagen' => CodigoQr::dataUriDecorado($enlace, $logo),
            'banco' => $banco, 'cuenta' => $cuenta, 'beneficiario' => $titular,
            'monto' => (float) $montoTexto, 'motivo' => $motivo, 'vigencia' => $vigencia,
            'enlace' => $enlace,
        ];
    }

    /**
     * Dirección pública con la que se arma el enlace del QR. Orden:
     * 1) storage/app/url-publica.txt (lo escribe tunel-qr.ps1 con la URL del túnel de Cloudflare),
     * 2) URL_PUBLICA del .env, 3) APP_URL.
     */
    public static function urlPublica(): string
    {
        // 0) En Docker: el contenedor "tunel" (cloudflared) informa su dirección pública en /quicktunnel
        if ($tunel = self::urlTunelDocker()) {
            return $tunel;
        }
        $archivo = storage_path('app/url-publica.txt');
        if (is_file($archivo) && preg_match('#^https://[A-Za-z0-9.-]+$#', $url = trim((string) file_get_contents($archivo)))) {
            return $url;
        }

        return rtrim((string) config('folkcost.url_publica'), '/');
    }

    /** Dirección https://….trycloudflare.com del túnel de Docker (si TUNEL_METRICAS está configurado y responde). */
    private static function urlTunelDocker(): ?string
    {
        $metricas = rtrim((string) config('folkcost.tunel_metricas'), '/');
        if ($metricas === '') {
            return null;
        }

        return Cache::remember('folkcost.url_tunel', 30, function () use ($metricas) {
            try {
                $host = Http::timeout(2)->get($metricas.'/quicktunnel')->json('hostname');
            } catch (\Throwable) {
                return null;
            }

            return is_string($host) && preg_match('#^[a-z0-9-]+\.trycloudflare\.com$#', $host) ? 'https://'.$host : null;
        });
    }

    /**
     * Enlace del QR: solo un token aleatorio (/pago/Xk3…). No lleva el código del pedido ni datos del cliente;
     * el token se busca en la tabla enlaces_pago. $concepto: 'a' = adelanto, 's' = saldo (pedidos); vacío en cotizaciones.
     */
    public static function enlacePago(string $codigo, CarbonInterface $vence, string $concepto = ''): string
    {
        return self::urlPublica().'/pago/'.\App\Models\EnlacePago::para($codigo, $concepto, $vence)->token;
    }

    public static function recibo(Pedido $pedido): array
    {
        $pedido->loadMissing(['cliente:id,name,email,telefono', 'vestimenta.danza', 'pagos', 'garantia', 'eventoRelacionado']);
        $negocio = Configuracion::todos();
        $enlace = self::enlaceVerificacion($pedido);

        return [
            'numero' => $pedido->codigo,
            'emitido_en' => now()->toIso8601String(),
            'negocio' => [
                'nombre' => $negocio['nombre_negocio'], 'giro' => $negocio['giro'], 'direccion' => $negocio['direccion'],
                'ciudad' => $negocio['ciudad'], 'telefono' => $negocio['telefono'], 'whatsapp' => $negocio['whatsapp'], 'correo' => $negocio['correo'],
                'moneda' => $negocio['moneda'],
            ],
            'cliente' => $pedido->cliente?->only(['name', 'email', 'telefono']),
            'pedido' => [
                'id' => $pedido->id, 'codigo' => $pedido->codigo, 'tipo' => $pedido->tipo, 'estado' => $pedido->estado,
                'estado_nombre' => Pedido::NOMBRES_ESTADO[$pedido->estado], 'traje' => $pedido->vestimenta?->nombre,
                'danza' => $pedido->vestimenta?->danza?->nombre, 'salida' => $pedido->salida, 'nombre_grupo' => $pedido->nombre_grupo,
                'evento' => $pedido->evento, 'fecha_entrega' => $pedido->fecha_entrega?->toDateString(),
                'fecha_devolucion' => $pedido->fecha_devolucion?->toDateString(), 'cantidad' => $pedido->cantidad,
            ],
            'lineas' => collect($pedido->tallas)->map(fn ($n, $t) => [
                'talla' => (string) $t, 'cantidad' => $n,
                'precio' => (float) ($pedido->precios_tallas[$t] ?? $pedido->precio_unitario),
                'subtotal' => (float) ($pedido->precios_tallas[$t] ?? $pedido->precio_unitario) * $n,
            ])->values(),
            'descuento' => $pedido->descuento,
            'recargo_atraso' => (float) $pedido->recargo_atraso,
            'cita_en' => $pedido->cita_en?->toIso8601String(),
            // Garantía que el cliente deja al recoger trajes alquilados (se le devuelve al devolverlos)
            'requisitos_recojo' => $pedido->esAlquiler() ? \App\Support\ReglasGarantia::requisitos((int) $pedido->cantidad) : [],
            'grupo_grande' => $pedido->esAlquiler() && \App\Support\ReglasGarantia::grupo((int) $pedido->cantidad) === 'grande',
            'garantia' => $pedido->garantia ? ['documento' => $pedido->garantia->documento, 'objetos_dejados' => $pedido->garantia->objetos_dejados,
                'monto_efectivo' => $pedido->garantia->monto_efectivo, 'registrada_en' => $pedido->garantia->registrada_en?->toIso8601String(),
                'devuelta_en' => $pedido->garantia->devuelta_en?->toIso8601String()] : null,
            // Foto del comprobante del pago por QR (solo con sesión: dueño o taller)
            'comprobante_url' => $pedido->comprobante_url,
            'comprobante_estado' => $pedido->comprobante_estado,
            'monto_total' => $pedido->monto_total,
            'adelanto_requerido' => $pedido->adelanto_requerido,
            'porcentaje_reserva' => $pedido->porcentajeAdelanto(),
            'pagos' => $pedido->pagos->map(fn ($p) => [
                'fecha' => $p->fecha_pago?->toDateString(), 'tipo' => $p->tipo, 'metodo' => $p->metodo, 'referencia' => $p->referencia, 'monto' => (float) $p->monto,
            ])->values(),
            'total_pagado' => $pedido->total_pagado,
            'saldo' => $pedido->saldo,
            'verificacion' => $enlace,
            'qr' => CodigoQr::dataUri($enlace, 4),
        ];
    }

    public static function firmaAdelanto(Cotizacion $c): string
    {
        return substr(hash_hmac('sha256', 'adelanto|'.$c->codigo.'|'.$c->id, (string) config('app.key')), 0, 16);
    }

    /** Recibo del adelanto pagado por QR para una cotización de confección. */
    public static function reciboAdelanto(Cotizacion $c): array
    {
        $c->loadMissing(['cliente:id,name,email,telefono', 'vestimenta.danza', 'pedido']);
        $negocio = Configuracion::todos();
        $enlace = rtrim(config('folkcost.frontend_url'), '/').'/verificar/'.$c->codigo.'?f='.self::firmaAdelanto($c);
        $total = (float) $c->monto_total;
        $adelanto = (float) $c->adelanto_monto;

        return [
            'numero' => $c->codigo.'-A',
            'emitido_en' => now()->toIso8601String(),
            'pagado_en' => $c->adelanto_en?->toIso8601String(),
            'negocio' => [
                'nombre' => $negocio['nombre_negocio'], 'giro' => $negocio['giro'], 'direccion' => $negocio['direccion'],
                'ciudad' => $negocio['ciudad'], 'telefono' => $negocio['telefono'], 'whatsapp' => $negocio['whatsapp'], 'correo' => $negocio['correo'],
                'titular_qr' => $negocio['titular_qr'] ?: $negocio['nombre_negocio'],
            ],
            'cliente' => $c->cliente?->only(['name', 'email', 'telefono']),
            'cotizacion' => $c->codigo,
            'pedido' => $c->pedido?->only(['id', 'codigo']),
            'traje' => $c->vestimenta?->nombre,
            'danza' => $c->vestimenta?->danza?->nombre,
            'cantidad' => $c->cantidad,
            'precio_unitario' => (float) $c->precio_unitario,
            'fecha_entrega' => $c->fecha_requerida?->toDateString(),
            'monto_total' => $total,
            'porcentaje' => (float) config('folkcost.porcentaje_adelanto_confeccion'),
            'adelanto' => $adelanto,
            'saldo' => max(0, $total - $adelanto),
            'metodo' => 'Pago con QR',
            'cita_en' => $c->cita_en?->toIso8601String(),
            'verificacion' => $enlace,
            'qr' => CodigoQr::dataUri($enlace, 4),
        ];
    }

    /** Lo que ve quien escanea el QR (sin datos personales completos). */
    public static function verificar(string $codigo, string $firma): ?array
    {
        if (str_starts_with($codigo, 'COT-')) {
            $c = Cotizacion::with(['cliente:id,name', 'vestimenta:id,nombre'])->where('codigo', $codigo)->first();
            if (! $c || ! $c->adelanto_en || ! hash_equals(self::firmaAdelanto($c), $firma)) {
                return null;
            }

            return [
                'valido' => true, 'codigo' => $c->codigo, 'tipo' => 'confeccion', 'estado' => 'Adelanto pagado el '.$c->adelanto_en->timezone(config('folkcost.zona_horaria'))->format('d/m/Y'),
                'cliente' => self::nombreCorto($c->cliente?->name), 'traje' => $c->vestimenta?->nombre, 'cantidad' => $c->cantidad,
                'fecha_entrega' => $c->fecha_requerida?->toDateString(), 'monto_total' => (float) $c->monto_total,
                'total_pagado' => (float) $c->adelanto_monto, 'saldo' => max(0, (float) $c->monto_total - (float) $c->adelanto_monto), 'reservado' => false,
            ];
        }
        $pedido = Pedido::with(['cliente:id,name', 'vestimenta:id,nombre'])->where('codigo', $codigo)->first();
        if (! $pedido || ! hash_equals(self::firma($pedido), $firma)) {
            return null;
        }
        $cliente = self::nombreCorto($pedido->cliente?->name);

        return [
            'valido' => true, 'codigo' => $pedido->codigo, 'tipo' => $pedido->tipo, 'estado' => Pedido::NOMBRES_ESTADO[$pedido->estado],
            'cliente' => $cliente, 'traje' => $pedido->vestimenta?->nombre, 'cantidad' => $pedido->cantidad,
            'fecha_entrega' => $pedido->fecha_entrega?->toDateString(), 'monto_total' => $pedido->monto_total,
            'total_pagado' => $pedido->total_pagado, 'saldo' => $pedido->saldo, 'reservado' => $pedido->reservado_en !== null,
        ];
    }

    private static function nombreCorto(?string $nombre): string
    {
        $partes = explode(' ', trim($nombre ?? ''));

        return ($partes[0] ?? '').(isset($partes[1]) ? ' '.Str::substr($partes[1], 0, 1).'.' : '');
    }
}
