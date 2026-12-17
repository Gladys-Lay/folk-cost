<?php

namespace App\Models;

use App\Support\Hoy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pedido extends Model
{
    protected $table = 'pedidos';

    public const ESTADOS = ['pendiente', 'reservado', 'en_confeccion', 'listo', 'entregado', 'devuelto', 'cancelado'];

    /**
     * Alquiler:   pendiente → reservado (adelanto) → entregado (el cliente tiene los trajes) → devuelto
     * Confección: pendiente → reservado (adelanto) → en confección → listo → entregado
     */
    public const TRANSICIONES = [
        'alquiler' => [
            'pendiente' => ['reservado', 'cancelado'],
            'reservado' => ['entregado', 'cancelado'],
            'entregado' => ['devuelto'],
            'devuelto' => [],
            'cancelado' => [],
        ],
        'confeccion' => [
            'pendiente' => ['reservado', 'cancelado'],
            'reservado' => ['en_confeccion', 'cancelado'],
            'en_confeccion' => ['listo', 'cancelado'],
            'listo' => ['entregado', 'cancelado'],
            'entregado' => [],
            'cancelado' => [],
        ],
    ];

    public const NOMBRES_ESTADO = [
        'pendiente' => 'Pendiente de adelanto',
        'reservado' => 'Reservado',
        'en_confeccion' => 'En confección',
        'listo' => 'Listo para entregar',
        'entregado' => 'Entregado',
        'devuelto' => 'Devuelto',
        'cancelado' => 'Cancelado',
    ];

    public const TIPOS = ['alquiler' => 'Alquiler', 'confeccion' => 'Confección'];

    /** Correcciones permitidas (deshacer un paso registrado por error): estado actual => estado al que vuelve. */
    public const CORRECCIONES = [
        'alquiler' => ['entregado' => 'reservado', 'devuelto' => 'entregado'],
        'confeccion' => ['entregado' => 'listo'],
    ];

    /** Estados a los que se puede corregir desde el actual (uno o más pasos hacia atrás). Ej.: Devuelto → [Entregado, Reservado]. */
    public static function correccionesPosibles(string $tipo, string $estado): array
    {
        $lista = [];
        while ($destino = self::CORRECCIONES[$tipo][$estado] ?? null) {
            $lista[] = $destino;
            $estado = $destino;
        }

        return $lista;
    }

    protected $fillable = [
        'codigo', 'tipo', 'user_id', 'vestimenta_id', 'cotizacion_id', 'evento_id', 'grupo', 'salida', 'nombre_grupo', 'otro_evento', 'cantidad', 'tallas',
        'precio_flete', 'costo_materiales', 'costo_mano_obra', 'recargo_grupo', 'ajuste', 'precio_unitario', 'precios_tallas', 'descuento', 'monto_total',
        'fecha_entrega', 'fecha_devolucion', 'estado', 'notas_cliente', 'notas_taller',
        'reservado_en', 'entregado_en', 'devuelto_en', 'reserva_confirmada_en', 'comprobante', 'comprobante_en', 'comprobante_estado', 'comprobante_motivo', 'comprobante_revisado_en', 'recibido_por', 'cita_en', 'recargo_atraso',
    ];

    protected $hidden = ['comprobante'];

    protected $appends = ['total_pagado', 'saldo', 'atraso', 'adelanto_requerido', 'comprobante_url', 'recargo_atraso_estimado', 'evento'];

    protected function casts(): array
    {
        return [
            'salida' => 'integer',
            'cantidad' => 'integer',
            'tallas' => 'array',
            'precios_tallas' => 'array',
            'descuento' => 'float',
            'reserva_confirmada_en' => 'datetime',
            'comprobante_en' => 'datetime',
            'comprobante_revisado_en' => 'datetime',
            'cita_en' => 'datetime',
            'recargo_atraso' => 'float',
            'precio_flete' => 'float',
            'costo_materiales' => 'float',
            'costo_mano_obra' => 'float',
            'recargo_grupo' => 'float',
            'ajuste' => 'float',
            'precio_unitario' => 'float',
            'monto_total' => 'float',
            'fecha_entrega' => 'date:Y-m-d',
            'fecha_devolucion' => 'date:Y-m-d',
            'reservado_en' => 'datetime',
            'entregado_en' => 'datetime',
            'devuelto_en' => 'datetime',
        ];
    }

    public static function grupoPara(int $cantidad): string
    {
        return $cantidad >= config('folkcost.grupo_grande_desde') ? 'grande' : 'pequeno';
    }

    /** "entrega" si no se entregó a tiempo, "devolucion" si no devolvieron a tiempo, o null. */
    public function getAtrasoAttribute(): ?string
    {
        $hoy = Hoy::inicio();
        if (in_array($this->estado, ['reservado', 'en_confeccion', 'listo'], true) && $this->fecha_entrega?->lt($hoy)) {
            // alquiler reservado sin recoger o confección sin entregar a tiempo
            return 'entrega';
        }
        if ($this->estado === 'entregado' && $this->fecha_devolucion?->lt($hoy)) {
            return 'devolucion';
        }

        return null;
    }

    /** Pedidos que todavía no terminaron (alquiler sin devolver, confección sin entregar). */
    public function scopeEnCurso(Builder $q): Builder
    {
        return $q->whereNotIn('estado', ['devuelto', 'cancelado'])
            ->where(fn ($w) => $w->where('tipo', 'alquiler')->orWhere('estado', '!=', 'entregado'));
    }

    /** Pedidos atrasados (para consultas). */
    public function scopeAtrasados(Builder $q): Builder
    {
        $hoy = Hoy::fecha();

        return $q->where(fn ($w) => $w
            ->where(fn ($a) => $a->whereIn('estado', ['reservado', 'en_confeccion', 'listo'])->whereDate('fecha_entrega', '<', $hoy))
            ->orWhere(fn ($a) => $a->where('estado', 'entregado')->whereDate('fecha_devolucion', '<', $hoy)));
    }

    public function getTotalPagadoAttribute(): float
    {
        $pagado = $this->relationLoaded('pagos')
            ? $this->pagos->sum('monto')
            : ($this->attributes['pagos_sum_monto'] ?? $this->pagos()->sum('monto'));

        return round((float) $pagado, 2);
    }

    public function getSaldoAttribute(): float
    {
        return round($this->monto_total + (float) ($this->recargo_atraso ?? 0) - $this->total_pagado, 2);
    }

    /** Recargo que se cobrará si sigue atrasada la devolución (porcentaje de Configuración, en bolivianos enteros). */
    public function getRecargoAtrasoEstimadoAttribute(): float
    {
        return $this->atraso === 'devolucion' ? (float) round($this->monto_total * (float) config('folkcost.porcentaje_atraso')) : 0.0;
    }

    /** Adelanto para reservar: el 30 % del total (configurable), redondeado al boliviano entero hacia arriba. */
    public function getAdelantoRequeridoAttribute(): float
    {
        return (float) max(1, (int) ceil(round($this->monto_total * $this->porcentajeAdelanto(), 2)));
    }

    /** El comprobante solo lo ve el dueño del pedido o el taller, por una ruta con sesión (no es público). */
    public function getComprobanteUrlAttribute(): ?string
    {
        return $this->comprobante ? url("api/comprobantes/{$this->id}") : null;
    }

    /** Nombre del evento: el del calendario (evento_id) o el que escribió el cliente si no está registrado (otro_evento). */
    public function getEventoAttribute(): ?string
    {
        return $this->evento_id ? $this->eventoRelacionado?->nombre : $this->otro_evento;
    }

    public function eventoRelacionado(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Evento::class, 'evento_id');
    }

    public function puedeCambiarA(string $estado): bool
    {
        return in_array($estado, self::TRANSICIONES[$this->tipo][$this->estado] ?? [], true);
    }

    public function esAlquiler(): bool
    {
        return $this->tipo === 'alquiler';
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function vestimenta(): BelongsTo
    {
        return $this->belongsTo(Vestimenta::class);
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(PedidoDetalle::class)->orderBy('id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(PedidoEstado::class)->orderBy('created_at')->orderBy('id');
    }

    public function cotizacion(): BelongsTo
    {
        return $this->belongsTo(Cotizacion::class);
    }

    public function prendas(): BelongsToMany
    {
        return $this->belongsToMany(Prenda::class, 'pedido_prendas')->withPivot('salida')->withTimestamps()->orderBy('prendas.codigo');
    }

    public function garantia(): HasOne
    {
        return $this->hasOne(Garantia::class);
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class)->orderBy('fecha_pago')->orderBy('id');
    }

    /** Alquiler: % de reserva. Confección: % de adelanto para empezar a confeccionar (ambos en Configuración). */
    public function porcentajeAdelanto(): float
    {
        return (float) config($this->tipo === 'confeccion' ? 'folkcost.porcentaje_adelanto_confeccion' : 'folkcost.porcentaje_reserva');
    }
}
