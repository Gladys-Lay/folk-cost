<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** El QR de pago ya no es una imagen subida: lo genera el sistema con una cuenta de demostración (datos ficticios). */
return new class extends Migration
{
    public function up(): void
    {
        $valores = [
            'banco_nombre' => 'Banco Andino (demo)', 'cuenta_numero' => '1000456789',
            'titular_qr' => 'FOLK COST TRAJES FOLKLORICOS', 'qr_pago' => null,
        ];
        foreach ($valores as $clave => $valor) {
            DB::table('configuraciones')->updateOrInsert(['clave' => $clave], ['valor' => $valor, 'updated_at' => now(), 'created_at' => now()]);
        }
        Cache::forget('configuracion');
    }

    public function down(): void {}
};
