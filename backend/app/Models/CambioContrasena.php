<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

class CambioContrasena extends Model
{
    protected $table = 'cambios_contrasena';

    protected $fillable = ['user_id', 'metodo', 'navegador', 'cambiado_en'];

    protected function casts(): array
    {
        return ['cambiado_en' => 'datetime'];
    }

    public static function registrar(User $usuario, string $metodo, Request $request): self
    {
        return self::create([
            'user_id' => $usuario->id,
            'metodo' => $metodo,
            'navegador' => Acceso::describirNavegador((string) $request->userAgent()),
            'cambiado_en' => now(),
        ]);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
