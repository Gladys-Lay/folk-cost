<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MovimientoInventario extends Model
{
    protected $table = 'movimientos_inventario';

    public const TIPOS = ['entrada', 'salida', 'ajuste'];

    protected $fillable = ['material_id', 'user_id', 'pedido_id', 'tipo', 'cantidad', 'stock_resultante', 'motivo'];

    protected function casts(): array
    {
        return ['cantidad' => 'float', 'stock_resultante' => 'float'];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }
}
