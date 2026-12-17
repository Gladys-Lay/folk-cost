<?php

namespace App\Models;

use App\Support\Hoy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vestimenta extends Model
{
    /** Días que un traje nuevo lleva la etiqueta «Novedad» en el catálogo. */
    public const DIAS_NOVEDAD = 30;

    protected $table = 'vestimentas';

    /** Categorías del catálogo (Unisex se muestra como "Ambos"). */
    public const TIPOS = ['Mujer', 'Hombre', 'Niño', 'Unisex'];

    public const TALLAS_ADULTO = ['S', 'M', 'L', 'XL'];
    public const TALLAS_NINO = ['4', '6', '8', '10', '12', '14'];
    public const COMPLEJIDADES = ['baja', 'media', 'alta'];

    protected $fillable = [
        'danza_id', 'nombre', 'tipo', 'descripcion', 'complejidad', 'costo_mano_obra', 'dias_confeccion',
        'precio_salida_1', 'precio_salida_2', 'precio_salida_3', 'recargo_tallas', 'oferta', 'oferta_hasta', 'imagen', 'destacado', 'activo',
    ];

    protected $hidden = ['imagen'];

    protected $appends = ['imagen_url', 'tallas', 'oferta_vigente'];

    protected function casts(): array
    {
        return [
            'costo_mano_obra' => 'float',
            'dias_confeccion' => 'integer',
            'precio_salida_1' => 'float',
            'precio_salida_2' => 'float',
            'precio_salida_3' => 'float',
            'recargo_tallas' => 'array',
            'oferta' => 'integer',
            'oferta_hasta' => 'date:Y-m-d',
            'destacado' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    /** Dirección pública de la foto (la sirve el backend en /imagenes/...). */
    public function getImagenUrlAttribute(): ?string
    {
        return $this->imagen ? url('imagenes/'.$this->imagen) : null;
    }

    /** Precio del flete por prenda según la salida (1, 2 o 3 = tercera o más). */
    public function precioSalida(int $salida): float
    {
        return (float) $this->{'precio_salida_'.min(max($salida, 1), 3)};
    }

    /** % de descuento que se aplica hoy (0 si no hay oferta o ya venció). */
    public function getOfertaVigenteAttribute(): int
    {
        if (! $this->oferta || ($this->oferta_hasta && $this->oferta_hasta->lt(Hoy::inicio()))) {
            return 0;
        }

        return (int) $this->oferta;
    }

    /** Bs extra por prenda de una talla (ej. XL lleva más tela). */
    public function recargoTalla(string $talla): int
    {
        return (int) (($this->recargo_tallas ?? [])[$talla] ?? 0);
    }


    /** Tallas que corresponden a la categoría: infantiles para Niño, S-XL para el resto. */
    public function getTallasAttribute(): array
    {
        return self::tallasDe($this->tipo);
    }

    public static function tallasDe(?string $tipo): array
    {
        return $tipo === 'Niño' ? self::TALLAS_NINO : self::TALLAS_ADULTO;
    }

    public function fotos(): HasMany
    {
        return $this->hasMany(VestimentaFoto::class)->orderBy('orden')->orderBy('id');
    }

    public function prendas(): HasMany
    {
        return $this->hasMany(Prenda::class);
    }

    public function scopeActivas(Builder $q): Builder
    {
        return $q->where('activo', true);
    }

    public function danza(): BelongsTo
    {
        return $this->belongsTo(Danza::class);
    }

    public function materiales(): BelongsToMany
    {
        return $this->belongsToMany(Material::class, 'vestimenta_material')
            ->withPivot(['id', 'componente', 'cantidad', 'personalizable'])
            ->withTimestamps()
            ->orderBy('vestimenta_material.id');
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }
}
