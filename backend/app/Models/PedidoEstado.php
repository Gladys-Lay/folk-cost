<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PedidoEstado extends Model
{
    protected $table = 'pedido_estados';

    protected $fillable = ['pedido_id', 'user_id', 'estado', 'comentario'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
