<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Completa las piezas de los trajes del catálogo inicial (diseño 2D de la confección):
 * pantalón en los trajes de varón y niño que no lo tenían, y blusa en los de mujer que solo tenían pedrería.
 * Solo agrega lo que falta: no toca los trajes que el taller ya cambió.
 */
return new class extends Migration
{
    /** [traje, material, pieza, cantidad, personalizable] */
    private const PIEZAS = [
        ['Traje de Moreno', 'Tela satinada', 'Pantalón', 2, true],
        ['Traje de Diablada', 'Tela satinada', 'Pantalón', 2, true],
        ['Traje tradicional de Tinku', 'Pana', 'Pantalón', 2, true],
        ['Traje de Kullawada', 'Tela satinada', 'Pantalón', 2, true],
        ['Traje de China Supay', 'Tela satinada', 'Blusa', 2, true],
        ['Traje de China Supay', 'Botas de caporal de cuero', 'Botas', 1, false],
        ['Traje de Llamerada (mujer)', 'Tela satinada', 'Blusa', 2, true],
        ['Traje de Kullawada (mujer)', 'Encaje sintético', 'Blusa', 2, true],
        ['Tinku infantil', 'Pana', 'Pantalón', 1, true],
        ['Diablada infantil', 'Tela satinada', 'Pantalón', 1, true],
        ['Kullawada infantil', 'Tela satinada', 'Pantalón', 1, true],
    ];

    public function up(): void
    {
        foreach (self::PIEZAS as [$traje, $material, $pieza, $cantidad, $personalizable]) {
            $vId = DB::table('vestimentas')->where('nombre', $traje)->value('id');
            $mId = DB::table('materiales')->where('nombre', $material)->value('id');
            if (! $vId || ! $mId) {
                continue;
            }
            $existe = DB::table('vestimenta_material')->where('vestimenta_id', $vId)->where('componente', $pieza)
                ->whereIn('material_id', DB::table('materiales')->where('categoria', DB::table('materiales')->where('id', $mId)->value('categoria'))->pluck('id'))->exists();
            if (! $existe) {
                DB::table('vestimenta_material')->insert(['vestimenta_id' => $vId, 'material_id' => $mId, 'componente' => $pieza,
                    'cantidad' => $cantidad, 'personalizable' => $personalizable, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Datos del catálogo: no se quitan al revertir
    }
};
