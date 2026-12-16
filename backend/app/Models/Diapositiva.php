<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Imagen del carrusel de la página principal. */
class Diapositiva extends Model
{
    protected $table = 'carrusel';

    protected $fillable = ['imagen', 'titulo', 'subtitulo', 'boton', 'enlace', 'orden', 'activo', 'actualizado_por'];

    protected $hidden = ['imagen'];

    protected $appends = ['imagen_url'];

    protected function casts(): array
    {
        return ['orden' => 'integer', 'activo' => 'boolean'];
    }

    public function getImagenUrlAttribute(): ?string
    {
        return url('imagenes/'.$this->imagen);
    }
}
