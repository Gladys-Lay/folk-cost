<?php

namespace App\Models;

use App\Support\Hoy;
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
        $hoy = Hoy::fecha();

        return $q->where('activo', true)
            ->where(fn ($w) => $w->whereDate('fecha_inicio', '>=', $hoy)->orWhereDate('fecha_fin', '>=', $hoy))
            ->orderBy('fecha_inicio');
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    /**
     * Lo que el cliente escribió o eligió como evento → evento_id si está en el calendario (mismo nombre, sin
     * importar mayúsculas), si no otro_evento con el texto. Así nunca se guarda el mismo dato dos veces.
     *
     * @return array{evento_id: ?int, otro_evento: ?string}
     */
    public static function resolver(?int $id, ?string $texto): array
    {
        if ($id && ($e = self::find($id))) {
            return ['evento_id' => $e->id, 'otro_evento' => null];
        }
        $texto = trim((string) $texto);
        if ($texto === '') {
            return ['evento_id' => null, 'otro_evento' => null];
        }
        $e = self::whereRaw('lower(nombre) = ?', [mb_strtolower($texto)])->first();

        return $e ? ['evento_id' => $e->id, 'otro_evento' => null] : ['evento_id' => null, 'otro_evento' => $texto];
    }
}
