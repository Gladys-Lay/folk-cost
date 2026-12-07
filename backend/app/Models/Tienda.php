<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tienda afiliada: la registra el administrador; sus trajes se alquilan por Folk Cost y paga una comisión. */
class Tienda extends Model
{
    protected $table = 'tiendas';

    public const GIROS = ['Alquiler de trajes', 'Confección de trajes', 'Alquiler y confección', 'Accesorios y bordados'];

    protected $fillable = [
        'nombre', 'giro', 'descripcion', 'direccion', 'ciudad', 'telefono', 'telefono_fijo', 'correo', 'mapa_url', 'horario',
        'foto', 'qr_pago', 'titular_qr', 'comision', 'activo',
    ];

    protected $hidden = ['foto', 'qr_pago'];

    protected $appends = ['foto_url', 'qr_url'];

    protected function casts(): array
    {
        return ['comision' => 'float', 'activo' => 'boolean'];
    }

    public function getFotoUrlAttribute(): ?string
    {
        return $this->foto ? url('imagenes/'.$this->foto) : null;
    }

    public function getQrUrlAttribute(): ?string
    {
        return $this->qr_pago ? url('imagenes/'.$this->qr_pago) : null;
    }

    public function danzas(): BelongsToMany
    {
        return $this->belongsToMany(Danza::class, 'danza_tienda');
    }

    public function vestimentas(): HasMany
    {
        return $this->hasMany(Vestimenta::class);
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }
}
