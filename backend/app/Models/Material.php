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

    /** Cuenta los trajes distintos que usan el material (no las filas de la receta). */
    public static function conteoTrajes(): array
    {
        return ['vestimentas as vestimentas_count' => fn ($q) => $q->select(\Illuminate\Support\Facades\DB::raw('count(distinct vestimentas.id)'))];
    }

    public function vestimentas(): BelongsToMany
    {
        return $this->belongsToMany(Vestimenta::class, 'vestimenta_material');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }

    /**
     * Registra un movimiento de inventario y actualiza el stock (dentro de una transacción).
     * entrada suma, salida resta, ajuste deja el stock en la cantidad contada.
     */
    public function moverStock(string $tipo, float $cantidad, ?User $usuario, string $motivo): ?MovimientoInventario
    {
        $material = self::lockForUpdate()->findOrFail($this->id);
        $nuevo = match ($tipo) {
            'entrada' => $material->stock + $cantidad,
            'salida' => $material->stock - $cantidad,
            'ajuste' => $cantidad,
        };
        abort_if($nuevo < 0, 422, "La salida es mayor que el stock disponible ({$material->stock} {$material->unidad}).");
        $movida = $tipo === 'ajuste' ? abs($nuevo - $material->stock) : $cantidad;
        if ($tipo === 'ajuste' && $movida == 0) {
            return null;   // el conteo coincide: no hay nada que registrar
        }
        $material->update(['stock' => round($nuevo, 2)]);
        $this->stock = $material->stock;

        return MovimientoInventario::create([
            'material_id' => $material->id, 'user_id' => $usuario?->id, 'tipo' => $tipo,
            'cantidad' => round($movida, 2), 'stock_resultante' => round($nuevo, 2), 'motivo' => $motivo,
        ]);
    }

    /** Trajes visibles cuya receta usa este material (al deshabilitarlo ya no se pueden cotizar). */
    public function trajesAfectados(): array
    {
        // Un traje puede usar el mismo material en varios componentes: se cuenta una sola vez
        return $this->vestimentas()->where('vestimentas.activo', true)->orderBy('vestimentas.nombre')->pluck('vestimentas.nombre')->unique()->values()->all();
    }
}
