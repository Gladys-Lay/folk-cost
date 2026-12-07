<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mensaje enviado desde el formulario de Contacto. */
class Consulta extends Model
{
    public const ASUNTOS = [
        'alquiler' => 'Alquiler de trajes',
        'confeccion' => 'Confección por cantidad',
        'ninos' => 'Trajes para niños',
        'otro' => 'Otra consulta',
    ];

    protected $fillable = ['user_id', 'nombre', 'email', 'telefono', 'asunto', 'mensaje', 'estado', 'respuesta', 'atendida_en'];

    protected function casts(): array
    {
        return ['atendida_en' => 'datetime'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
