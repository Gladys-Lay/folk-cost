<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    protected $table = 'materiales';

    public const CATEGORIAS = ['Tela', 'Decoración', 'Pedrería', 'Bordado', 'Accesorio'];
    public const UNIDADES = ['metro', 'unidad', 'par', 'docena', 'carrete', 'bolsa'];

    /** Tonos de las telas del catálogo inicial (las demás: todos). Ids de config('folkcost.tonos'). */
    public const COLORES_INICIALES = [
        'Terciopelo alemán' => ['verde', 'guindo', 'rojo', 'azul', 'morado', 'negro'],
        'Terciopelo nacional' => ['guindo', 'rojo', 'azul', 'negro'],
        'Brocado importado' => ['guindo', 'morado', 'negro', 'perla'],
        'Pana' => ['verde', 'oliva', 'guindo', 'negro'],
        'Raso' => ['verde', 'rojo', 'azul', 'perla', 'negro'],
        'Encaje francés' => ['perla', 'negro'],
        'Encaje sintético' => ['perla', 'negro', 'rojo'],
        'Tejido de aguayo' => [],
    ];

    protected $fillable = ['nombre', 'categoria', 'unidad', 'precio_unitario', 'stock', 'stock_minimo', 'colores', 'activo'];

    protected $appends = ['stock_bajo'];

    protected function casts(): array
    {
        return [
            'precio_unitario' => 'float',
            'colores' => 'array',
            'stock' => 'float',
            'stock_minimo' => 'float',
            'activo' => 'boolean',
        ];
    }

    public function getStockBajoAttribute(): bool
    {
        return $this->stock <= $this->stock_minimo;
    }

    public function scopeActivos(Builder $q): Builder
    {
        return $q->where('activo', true);
    }

    public function vestimentas(): BelongsToMany
    {
        return $this->belongsToMany(Vestimenta::class, 'vestimenta_material');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }
}
