<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El QR de pago ya no muestra "(demo)" en el nombre del banco, y el mapa de ejemplo apunta a la zona Los Andes.
 * Solo cambia los valores de ejemplo: lo que el negocio escribió en Configuración no se toca.
 */
return new class extends Migration
{
    private const CAMBIOS = [
        'banco_nombre' => ['Banco Andino (demo)', 'Banco Andino'],
        'mapa_url' => ['https://maps.google.com/?q=Gran+Poder+La+Paz', 'https://maps.google.com/?q=Zona+Los+Andes,+La+Paz,+Bolivia'],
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
