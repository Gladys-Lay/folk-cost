<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Entrada o fiesta folklórica (Gran Poder, Carnaval de Oruro...). */
class Evento extends Model
{
    protected $table = 'eventos';

    protected $fillable = ['nombre', 'fecha_inicio', 'fecha_fin', 'ciudad', 'lugar', 'descripcion', 'imagen', 'activo'];

    protected $hidden = ['imagen'];

    protected $appends = ['imagen_url'];

    protected function casts(): array
    {
        return ['fecha_inicio' => 'date:Y-m-d', 'fecha_fin' => 'date:Y-m-d', 'activo' => 'boolean'];
    }

    public function getImagenUrlAttribute(): ?string
    {
        return $this->imagen ? url('imagenes/'.$this->imagen) : null;
    }

    /** Eventos que todavía no terminaron. */
    public function scopeProximos(Builder $q): Builder
    {
        $hoy = now()->toDateString();

        return $q->where('activo', true)
            ->where(fn ($w) => $w->whereDate('fecha_inicio', '>=', $hoy)->orWhereDate('fecha_fin', '>=', $hoy))
            ->orderBy('fecha_inicio');
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }
}
