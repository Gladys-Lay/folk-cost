<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pago extends Model
{
    protected $table = 'pagos';

    public const METODOS = ['efectivo', 'transferencia', 'qr'];

    public const TIPOS = ['adelanto' => 'Adelanto (reserva)', 'saldo' => 'Saldo', 'recargo' => 'Recargo por atraso', 'otro' => 'Otro'];

    protected $fillable = ['pedido_id', 'user_id', 'tipo', 'monto', 'metodo', 'referencia', 'fecha_pago'];

    protected function casts(): array
    {
        return ['monto' => 'float', 'fecha_pago' => 'date:Y-m-d'];
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
