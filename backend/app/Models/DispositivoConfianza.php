<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DispositivoConfianza extends Model
{
    protected $table = 'dispositivos_confianza';

    protected $fillable = ['user_id', 'huella', 'navegador', 'ultimo_uso'];

    protected function casts(): array
    {
        return ['ultimo_uso' => 'datetime'];
    }

    public static function huella(string $dispositivo): string
    {
        return hash_hmac('sha256', $dispositivo, (string) config('app.key'));
    }
}
