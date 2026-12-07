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

    protected $fillable = ['nombre', 'categoria', 'unidad', 'precio_unitario', 'stock', 'stock_minimo', 'activo'];

    protected $appends = ['stock_bajo'];

    protected function casts(): array
    {
        return [
            'precio_unitario' => 'float',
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
