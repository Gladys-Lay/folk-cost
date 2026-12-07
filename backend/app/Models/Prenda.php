<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Un traje físico del taller (una prenda de una talla) que se flete una y otra vez. */
class Prenda extends Model
{
    protected $table = 'prendas';

    public const ESTADOS = ['disponible', 'reservada', 'alquilada', 'mantenimiento', 'baja'];

    public const NOMBRES_ESTADO = [
        'disponible' => 'Disponible',
        'reservada' => 'Reservada',
        'alquilada' => 'Alquilada',
        'mantenimiento' => 'En mantenimiento',
        'baja' => 'De baja',
    ];

    protected $fillable = ['vestimenta_id', 'codigo', 'talla', 'salidas', 'estado', 'notas'];

    protected $appends = ['proxima_salida', 'nombre_salida'];

    protected function casts(): array
    {
        return ['salidas' => 'integer'];
    }

    /** 1, 2 o 3 (3 = tercera o más): define el precio del flete. */
    public function getProximaSalidaAttribute(): int
    {
        return min($this->salidas + 1, 3);
    }

    public function getNombreSalidaAttribute(): string
    {
        return self::nombreSalida($this->salidas + 1);
    }

    public static function nombreSalida(int $n): string
    {
        return match (true) {
            $n <= 1 => '1ra salida (estreno)',
            $n === 2 => '2da salida',
            $n === 3 => '3ra salida',
            default => "{$n}ª salida",
        };
    }

    /** Prendas que se pueden fletar en la salida indicada (3 = tercera o más). */
    public function scopeDisponiblesEnSalida(Builder $q, int $salida): Builder
    {
        $q->where('estado', 'disponible');

        return $salida >= 3 ? $q->where('salidas', '>=', 2) : $q->where('salidas', $salida - 1);
    }

    public function vestimenta(): BelongsTo
    {
        return $this->belongsTo(Vestimenta::class);
    }

    public function pedidos(): BelongsToMany
    {
        return $this->belongsToMany(Pedido::class, 'pedido_prendas')->withPivot('salida')->withTimestamps();
    }
}
