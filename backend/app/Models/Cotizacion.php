<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Cotización de confección: solicitada → enviada (con precio) → aceptada (se crea el pedido) | rechazada | vencida. */
class Cotizacion extends Model
{
    protected $table = 'cotizaciones';

    public const ESTADOS = ['solicitada', 'enviada', 'aceptada', 'rechazada', 'vencida'];

    public const NOMBRES_ESTADO = [
        'solicitada' => 'Solicitada (por revisar)',
        'enviada' => 'Enviada al cliente',
        'aceptada' => 'Aceptada',
        'rechazada' => 'Rechazada',
        'vencida' => 'Vencida',
    ];

    protected $fillable = [
        'codigo', 'user_id', 'vestimenta_id', 'nombre_grupo', 'evento', 'grupo', 'cantidad', 'tallas', 'elecciones', 'calculo',
        'precio_calculado', 'ajuste', 'precio_unitario', 'monto_total', 'fecha_requerida', 'notas_cliente', 'mensaje_taller',
        'estado', 'valida_hasta', 'enviada_en', 'respondida_en',
        'cita_en', 'cita_estado', 'adelanto_monto', 'adelanto_en', 'adelanto_comprobante',
    ];

    /** La ruta del comprobante no se expone: la foto se pide por su propio endpoint con sesión. */
    protected $hidden = ['adelanto_comprobante'];

    protected $appends = ['adelanto_requerido', 'tiene_comprobante'];

    public const ESTADOS_CITA = ['pendiente' => 'Programada', 'atendida' => 'Atendida', 'no_asistio' => 'No asistió'];

    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'tallas' => 'array',
            'elecciones' => 'array',
            'calculo' => 'array',
            'precio_calculado' => 'float',
            'ajuste' => 'float',
            'precio_unitario' => 'float',
            'monto_total' => 'float',
            'fecha_requerida' => 'date:Y-m-d',
            'valida_hasta' => 'date:Y-m-d',
            'enviada_en' => 'datetime',
            'respondida_en' => 'datetime',
            'cita_en' => 'datetime',
            'adelanto_monto' => 'float',
            'adelanto_en' => 'datetime',
        ];
    }

    /** Adelanto que se paga por QR para empezar la confección (mismo porcentaje que la reserva, en Bs enteros). */
    public function getAdelantoRequeridoAttribute(): int
    {
        return (int) max(1, (int) ceil(round((float) $this->monto_total * (float) config('folkcost.porcentaje_reserva'), 2)));
    }

    public function getTieneComprobanteAttribute(): bool
    {
        return (bool) $this->adelanto_comprobante;
    }

    /** Una cotización enviada vence si pasó su fecha de validez sin respuesta. */
    public function estaVencida(): bool
    {
        return $this->estado === 'enviada' && $this->valida_hasta && $this->valida_hasta->lt(now()->startOfDay());
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function vestimenta(): BelongsTo
    {
        return $this->belongsTo(Vestimenta::class);
    }

    public function pedido(): HasOne
    {
        return $this->hasOne(Pedido::class);
    }
}
