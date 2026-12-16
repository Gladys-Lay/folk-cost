<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Garantía que deja el cliente al recoger un alquiler (documento, objetos y/o efectivo). */
class Garantia extends Model
{
    /** Tipos de documento: solo se guarda el tipo, nunca el número ni los datos del documento. */
    public const DOCUMENTOS = [
        'carnet_factura_luz' => 'Carnet de identidad + factura de luz',
        'carnet_factura_agua' => 'Carnet de identidad + factura de agua',
        'carnet_factura_gas' => 'Carnet de identidad + factura de gas',
        'carnet' => 'Carnet de identidad',
        'factura_luz' => 'Factura de luz',
        'factura_agua' => 'Factura de agua',
        'factura_gas' => 'Factura de gas',
        'ninguno' => 'Ningún documento',
    ];

    protected $fillable = ['pedido_id', 'tipo_documento', 'objetos_dejados', 'monto_efectivo', 'observaciones',
        'registrada_en', 'registrada_por', 'devuelta_en', 'devuelta_por'];

    protected $appends = ['documento', 'devuelta'];

    protected function casts(): array
    {
        return ['monto_efectivo' => 'float', 'registrada_en' => 'datetime', 'devuelta_en' => 'datetime'];
    }

    public function getDocumentoAttribute(): string
    {
        return self::DOCUMENTOS[$this->tipo_documento] ?? $this->tipo_documento;
    }

    public function getDevueltaAttribute(): bool
    {
        return $this->devuelta_en !== null;
    }

    /** Resumen en una línea: "Carnet + factura de luz · Bs 100 en efectivo · Celular". */
    public function resumen(): string
    {
        return implode(' · ', array_filter([
            $this->tipo_documento !== 'ninguno' ? $this->documento : null,
            $this->monto_efectivo > 0 ? 'Bs '.number_format($this->monto_efectivo, 2, ',', '.').' en efectivo' : null,
            $this->objetos_dejados ?: null,
        ])) ?: 'Sin garantía';
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function quienRegistro(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrada_por');
    }

    public function quienDevolvio(): BelongsTo
    {
        return $this->belongsTo(User::class, 'devuelta_por');
    }
}
