<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Diseño 2D de la confección: el cliente elige la tela y el TONO de cada pieza (chaqueta, pantalón, pollera...).
 * - materiales.colores: tonos en que el taller consigue cada tela (null = todos; [] = ninguno, ej. aguayo multicolor).
 * - cotizaciones.colores: el diseño que eligió el cliente (pieza → tela y tono). El color no cambia el precio.
 */
return new class extends Migration
{
    /** Tonos disponibles de las telas del catálogo inicial (las demás: todos). */
    public const COLORES_INICIALES = [
        'Terciopelo alemán' => ['verde', 'guindo', 'rojo', 'azul', 'morado', 'negro'],
        'Terciopelo nacional' => ['guindo', 'rojo', 'azul', 'negro'],
        'Brocado importado' => ['guindo', 'morado', 'negro', 'perla'],
        'Pana' => ['verde', 'oliva', 'guindo', 'negro'],
        'Raso' => ['verde', 'rojo', 'azul', 'perla', 'negro'],
        'Encaje francés' => ['perla', 'negro'],
        'Encaje sintético' => ['perla', 'negro', 'rojo'],
        'Tejido de aguayo' => [],
    ];

    public function up(): void
    {
        Schema::table('materiales', fn (Blueprint $t) => $t->json('colores')->nullable()->after('stock_minimo'));
        Schema::table('cotizaciones', fn (Blueprint $t) => $t->json('colores')->nullable()->after('elecciones'));

        foreach (self::COLORES_INICIALES as $nombre => $colores) {
            DB::table('materiales')->where('nombre', $nombre)->where('categoria', 'Tela')->update(['colores' => json_encode($colores)]);
        }
    }

    public function down(): void
    {
        Schema::table('cotizaciones', fn (Blueprint $t) => $t->dropColumn('colores'));
        Schema::table('materiales', fn (Blueprint $t) => $t->dropColumn('colores'));
    }
};
