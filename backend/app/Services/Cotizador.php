<?php

namespace App\Services;

use App\Models\Material;
use App\Models\Pedido;
use App\Models\Vestimenta;
use Illuminate\Validation\ValidationException;

/**
 * Calcula precios.
 *
 * ALQUILER (trajes disponibles):
 *   precio por prenda = precio de la salida (1ra estreno, 2da, 3ra o más) + recargo de la talla − oferta (%)
 *   reserva = 30 % del total, redondeado hacia arriba
 *
 * CONFECCIÓN (prendas nuevas para el cliente, por ejemplo una fraternidad):
 *   materiales     = suma de los materiales elegidos (cantidad × precio)
 *   mano de obra   = mano de obra del modelo × (1 + recargo por complejidad)
 *   utilidad       = (materiales + mano de obra) × margen del taller (20 %)
 *   recargo grupo  = (materiales + mano de obra + utilidad) × 30 %   (solo si son menos de 24 prendas)
 *   precio por prenda = materiales + mano de obra + utilidad + recargo + ajuste del taller
 *
 *   total = precio por prenda × cantidad
 */
class Cotizador
{
    /**
     * Alquiler: precio por prenda según la salida + recargo de la talla (ej. XL +10), menos la oferta vigente.
     * Todos los precios por prenda son números enteros (bolivianos), para que no haya centavos sueltos.
     *
     * @param  int|array<string, int>  $tallas  cantidad total o {"S": 4, "XL": 2}
     */
    public function alquiler(Vestimenta $vestimenta, int|array $tallas, int $salida = 1): array
    {
        $salida = min(max($salida, 1), 3);
        if (is_int($tallas)) {
            $tallas = [$vestimenta->tallas[0] => $tallas]; // sin desglose: precio base
        }
        $base = (int) round($vestimenta->precioSalida($salida));
        $oferta = $vestimenta->oferta_vigente;
        $cantidad = 0;
        $subtotal = 0;
        $total = 0;
        $precios = [];
        $lineas = [];
        foreach ($tallas as $talla => $n) {
            $n = (int) $n;
            $talla = (string) $talla;
            $recargo = $vestimenta->recargoTalla($talla);
            $lista = $base + $recargo;
            $final = (int) round($lista * (100 - $oferta) / 100);
            $precios[$talla] = $final;
            $lineas[] = ['talla' => $talla, 'cantidad' => $n, 'recargo_talla' => $recargo, 'precio_lista' => $lista, 'precio' => $final, 'subtotal' => $final * $n];
            $cantidad += $n;
            $subtotal += $lista * $n;
            $total += $final * $n;
        }
        $porcentaje = (float) config('folkcost.porcentaje_reserva');

        return [
            'tipo' => 'alquiler',
            'vestimenta_id' => $vestimenta->id,
            'cantidad' => $cantidad,
            'grupo' => Pedido::grupoPara($cantidad),
            'salida' => $salida,
            'precio_flete' => (float) $base,
            'oferta' => $oferta,
            'precios_tallas' => $precios,
            'lineas' => $lineas,
            'precio_unitario' => (float) (int) round($base * (100 - $oferta) / 100),
            'subtotal' => (float) $subtotal,
            'descuento' => (float) ($subtotal - $total),
            'monto_total' => (float) $total,
            'porcentaje_reserva' => $porcentaje,
            'adelanto_minimo' => (float) max(1, (int) ceil(round($total * $porcentaje, 2))),
        ];
    }

    /**
     * @param  array<int, int>  $elecciones  [id de la fila de la receta => id del material elegido]
     */
    public function confeccion(Vestimenta $vestimenta, int $cantidad, array $elecciones = [], float $ajuste = 0): array
    {
        $grupo = Pedido::grupoPara($cantidad);
        [$lineas, $materialesBase] = $this->lineas($vestimenta, $elecciones);

        $materiales = round(array_sum(array_column($lineas, 'subtotal')), 2);
        $factor = (float) (config('folkcost.recargo_complejidad')[$vestimenta->complejidad] ?? 0);
        $manoObra = round($vestimenta->costo_mano_obra * (1 + $factor), 2);
        $margen = (float) config('folkcost.margen_confeccion');
        $utilidad = round(($materiales + $manoObra) * $margen, 2);
        $porcentajeGrupo = $grupo === 'pequeno' ? (float) config('folkcost.recargo_grupo_pequeno') : 0.0;
        $recargo = round(($materiales + $manoObra + $utilidad) * $porcentajeGrupo, 2);
        $calculado = round($materiales + $manoObra + $utilidad + $recargo, 2);
        // El precio por prenda se redondea al boliviano entero (hacia arriba)
        $precio = (float) (int) ceil(round(max($calculado + $ajuste, 1), 2));

        return [
            'tipo' => 'confeccion',
            'vestimenta_id' => $vestimenta->id,
            'cantidad' => $cantidad,
            'grupo' => $grupo,
            'lineas' => $lineas,
            'materiales_modelo' => $materialesBase,
            'costo_materiales' => $materiales,
            'factor_complejidad' => $factor,
            'costo_mano_obra' => $manoObra,
            'porcentaje_utilidad' => $margen,
            'utilidad' => $utilidad,
            'porcentaje_recargo_grupo' => $porcentajeGrupo,
            'recargo_grupo' => $recargo,
            'precio_calculado' => $calculado,
            'ajuste' => round($ajuste, 2),
            'precio_unitario' => $precio,
            'monto_total' => round($precio * $cantidad, 2),
            'dias_confeccion' => $vestimenta->dias_confeccion,
            'grupo_grande_desde' => (int) config('folkcost.grupo_grande_desde'),
        ];
    }

    /** Tonos del sistema por id: ['verde' => ['id','nombre','hex'], ...]. */
    public static function tonos(): array
    {
        return array_column(config('folkcost.tonos'), null, 'id');
    }

    /** Tonos en que se consigue un material (null en la base = todos). */
    public static function coloresDe(?array $colores): array
    {
        return $colores === null ? array_keys(self::tonos()) : array_values(array_intersect(array_keys(self::tonos()), $colores));
    }

    /**
     * Diseño 2D: el tono de cada pieza con tela personalizable. Valida que el tono exista en la tela elegida.
     * Una pieza sin tono enviado toma el primero disponible. Devuelve [{componente, material, tono, nombre, hex}].
     *
     * @param  array<string, string>  $colores  [pieza => id del tono]
     */
    public function diseno(array $lineas, array $colores): array
    {
        $piezas = [];
        foreach ($lineas as $l) {
            if ($l['personalizable'] && $l['categoria'] === 'Tela' && ! isset($piezas[$l['componente']])) {
                $piezas[$l['componente']] = $l;
            }
        }
        if ($extra = array_diff(array_keys($colores), array_keys($piezas))) {
            throw ValidationException::withMessages(['colores' => 'La pieza "'.reset($extra).'" no se puede cambiar de color.']);
        }
        $tonos = self::tonos();
        $materiales = Material::whereIn('id', array_column($piezas, 'material_id'))->get(['id', 'colores'])->keyBy('id');
        $diseno = [];
        foreach ($piezas as $pieza => $l) {
            $posibles = self::coloresDe($materiales[$l['material_id']]->colores ?? null);
            $tono = $colores[$pieza] ?? ($posibles[0] ?? null);
            if ($tono === null) {
                continue;   // tela de un solo diseño (ej. aguayo multicolor)
            }
            if (! in_array($tono, $posibles, true)) {
                $nombre = $tonos[$tono]['nombre'] ?? $tono;
                throw ValidationException::withMessages(['colores' => "La tela {$l['material']} de la pieza {$pieza} no viene en {$nombre}. Elige otro tono."]);
            }
            $diseno[] = ['componente' => $pieza, 'material' => $l['material'], 'tono' => $tono, 'nombre' => $tonos[$tono]['nombre'], 'hex' => $tonos[$tono]['hex']];
        }

        return $diseno;
    }

    /** Materiales de la receta con las elecciones del cliente. Devuelve [líneas, costo de los materiales del modelo]. */
    private function lineas(Vestimenta $vestimenta, array $elecciones): array
    {
        $vestimenta->loadMissing('materiales');
        $receta = $vestimenta->materiales;

        if ($receta->isEmpty()) {
            throw ValidationException::withMessages(['vestimenta_id' => 'Este modelo todavía no tiene materiales registrados para personalizar.']);
        }

        $desconocidos = array_diff(array_keys($elecciones), $receta->pluck('pivot.id')->all());
        if ($desconocidos) {
            throw ValidationException::withMessages(['elecciones' => 'La personalización enviada no corresponde a este modelo.']);
        }

        $elegidos = Material::activos()->whereIn('id', array_unique(array_map('intval', $elecciones)))->get()->keyBy('id');

        $lineas = [];
        $base = 0.0;
        foreach ($receta as $original) {
            $filaId = $original->pivot->id;
            $material = $original;
            $cantidad = (float) $original->pivot->cantidad;
            $base += $cantidad * $original->precio_unitario;

            if (array_key_exists($filaId, $elecciones) && (int) $elecciones[$filaId] !== $original->id) {
                $elegido = $elegidos->get((int) $elecciones[$filaId]);
                if (! $original->pivot->personalizable) {
                    throw ValidationException::withMessages(['elecciones' => "El componente \"{$original->pivot->componente}\" no se puede personalizar."]);
                }
                if (! $elegido || $elegido->categoria !== $original->categoria) {
                    throw ValidationException::withMessages(['elecciones' => "Para \"{$original->pivot->componente}\" solo puedes elegir materiales de la categoría {$original->categoria}."]);
                }
                $material = $elegido;
            }

            if (! $material->activo) {
                throw ValidationException::withMessages(['elecciones' => "El material \"{$material->nombre}\" ya no está disponible. Elige otro."]);
            }

            $lineas[] = [
                'receta_id' => $filaId,
                'componente' => $original->pivot->componente,
                'personalizable' => (bool) $original->pivot->personalizable,
                'material_id' => $material->id,
                'material' => $material->nombre,
                'categoria' => $material->categoria,
                'unidad' => $material->unidad,
                'cantidad' => $cantidad,
                'precio_unitario' => round($material->precio_unitario, 2),
                'subtotal' => round($cantidad * $material->precio_unitario, 2),
            ];
        }

        return [$lineas, round($base, 2)];
    }
}
