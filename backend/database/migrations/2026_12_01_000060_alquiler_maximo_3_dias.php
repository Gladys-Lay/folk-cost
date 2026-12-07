<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** El alquiler dura como máximo 3 días; pasada la fecha de devolución se cobra 10 % extra. */
return new class extends Migration
{
    public function up(): void
    {
        $valores = ['dias_max_flete' => '3', 'porcentaje_atraso' => '0.1'];
        foreach ($valores as $clave => $valor) {
            DB::table('configuraciones')->updateOrInsert(['clave' => $clave], ['valor' => $valor, 'updated_at' => now(), 'created_at' => now()]);
        }
        DB::table('configuraciones')->where('clave', 'politicas')->update([
            'valor' => DB::raw("REPLACE(valor, 'recargo del 15 %', 'recargo del 10 %')"),
        ]);
        Cache::forget('configuracion');
    }

    public function down(): void {}
};
