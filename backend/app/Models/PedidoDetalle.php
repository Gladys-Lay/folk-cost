<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PedidoDetalle extends Model
{
    protected $table = 'pedido_detalles';

    protected $fillable = ['pedido_id', 'material_id', 'componente', 'cantidad', 'precio_unitario', 'subtotal'];

    protected function casts(): array
    {
        return ['cantidad' => 'float', 'precio_unitario' => 'float', 'subtotal' => 'float'];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
