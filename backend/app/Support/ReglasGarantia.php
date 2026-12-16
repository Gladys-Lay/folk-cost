<?php

namespace App\Support;

use App\Models\Pedido;

/**
 * Garantía del alquiler según el tamaño del grupo (se configura en Admin → Configuración → Alquiler).
 * - Grupo pequeño (menos de 'grupo_grande_desde' prendas): cada cliente deja su documento (carnet y factura).
 * - Grupo grande (fraternidades, bloques): deja el ENCARGADO su carnet y factura, más efectivo por prenda,
 *   porque una sola persona responde por muchos trajes.
 */
class ReglasGarantia
{
    public static function grupo(int $cantidad): string
    {
        return $cantidad >= (int) config('folkcost.grupo_grande_desde') ? 'grande' : 'pequeno';
    }

    /** Efectivo mínimo que se pide en garantía (solo grupos grandes). */
    public static function efectivoMinimo(int $cantidad): int
    {
        return self::grupo($cantidad) === 'grande' ? $cantidad * max(0, (int) config('folkcost.garantia_efectivo_prenda')) : 0;
    }

    /** Lo que el cliente debe llevar al recoger (una línea cada cosa). */
    public static function requisitos(int $cantidad): array
    {
        if (self::grupo($cantidad) === 'pequeno') {
            return config('folkcost.requisitos_alquiler');
        }
        $lineas = config('folkcost.requisitos_alquiler_grande');
        if ($min = self::efectivoMinimo($cantidad)) {
            $porPrenda = (int) config('folkcost.garantia_efectivo_prenda');
            $lineas[] = "Bs {$min} en efectivo (Bs {$porPrenda} por prenda), que se devuelven al entregar los trajes";
        }

        return $lineas;
    }

    /** Resumen para el panel y las validaciones. */
    public static function de(Pedido $pedido): array
    {
        $cantidad = (int) $pedido->cantidad;

        return ['grupo' => self::grupo($cantidad), 'cantidad' => $cantidad, 'efectivo_minimo' => self::efectivoMinimo($cantidad),
            'exige_carnet' => self::grupo($cantidad) === 'grande', 'requisitos' => self::requisitos($cantidad)];
    }

    /** Mensaje de error si la garantía no cumple la regla de su grupo; null si está bien. */
    public static function error(Pedido $pedido, array $g): ?string
    {
        $r = self::de($pedido);
        $tipo = (string) ($g['tipo_documento'] ?? '');
        $efectivo = (int) ($g['monto_efectivo'] ?? 0);
        if ($tipo === 'ninguno' && $efectivo <= 0 && trim((string) ($g['objetos_dejados'] ?? '')) === '') {
            return 'Sin documento, indica los objetos o el efectivo que deja el cliente.';
        }
        if ($r['exige_carnet'] && ! str_starts_with($tipo, 'carnet')) {
            return "Es un grupo grande ({$r['cantidad']} prendas): el encargado debe dejar su carnet de identidad.";
        }
        if ($efectivo < $r['efectivo_minimo']) {
            return "Es un grupo grande ({$r['cantidad']} prendas): la garantía en efectivo es de al menos Bs {$r['efectivo_minimo']}.";
        }

        return null;
    }
}
