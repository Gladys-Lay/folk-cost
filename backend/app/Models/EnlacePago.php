<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Enlace del QR de pago. El QR solo lleva un token aleatorio (/pago/Xk3…): quien lo escanea
 * no ve el código del pedido ni datos del cliente; el sistema busca aquí a qué pago corresponde.
 */
class EnlacePago extends Model
{
    protected $table = 'enlaces_pago';

    protected $fillable = ['token', 'codigo', 'pedido_id', 'cotizacion_id', 'concepto', 'vence'];

    protected function casts(): array
    {
        return ['vence' => 'date'];
    }

    /** Mismo pedido, concepto y vigencia → mismo token (el QR no cambia cada vez que se abre). */
    public static function para(string $codigo, string $concepto, CarbonInterface $vence): self
    {
        $dia = $vence->format('Y-m-d');
        $enlace = self::where('codigo', $codigo)->where('concepto', $concepto)->whereDate('vence', $dia)->first();

        return $enlace ?? self::create([
            'token' => self::tokenNuevo(), 'codigo' => $codigo, 'concepto' => $concepto, 'vence' => $dia,
            'pedido_id' => Pedido::where('codigo', $codigo)->value('id'),
            'cotizacion_id' => Cotizacion::where('codigo', $codigo)->value('id'),
        ]);
    }

    public function pedido(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function cotizacion(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Cotizacion::class);
    }

    private static function tokenNuevo(): string
    {
        do {
            $token = Str::random(12);   // 62^12 combinaciones: imposible de adivinar
        } while (self::where('token', $token)->exists());

        return $token;
    }
}
