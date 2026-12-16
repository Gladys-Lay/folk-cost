<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Textos del negocio según el informe: el sistema se basa en los puestos de la zona Los Andes de La Paz
 * (no en una tienda específica). Solo cambia los valores que siguen siendo los de ejemplo:
 * si el negocio ya escribió los suyos en Configuración, no se tocan.
 */
return new class extends Migration
{
    private const CAMBIOS = [
        'descripcion' => [
            'Taller paceño dedicado al alquiler y la confección de trajes de morenada, caporales, diablada, tinku, saya y más, para personas, fraternidades y bloques.',
            'Alquiler y confección de trajes de morenada, caporales, diablada, tinku, saya, llamerada y kullawada para personas, fraternidades, bloques y colegios, con la forma de trabajar de los puestos de la zona Los Andes de La Paz.',
        ],
        'direccion' => ['Calle Los Andes 1234, zona Gran Poder', 'Zona Los Andes'],
    ];

    public function up(): void
    {
        foreach (self::CAMBIOS as $clave => [$antes, $ahora]) {
            DB::table('configuraciones')->where('clave', $clave)->where('valor', $antes)->update(['valor' => $ahora, 'updated_at' => now()]);
        }
        cache()->forget('configuracion');
    }

    public function down(): void
    {
        foreach (self::CAMBIOS as $clave => [$antes, $ahora]) {
            DB::table('configuraciones')->where('clave', $clave)->where('valor', $ahora)->update(['valor' => $antes]);
        }
        cache()->forget('configuracion');
    }
};
