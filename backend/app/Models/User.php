<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROL_ADMIN = 'admin';
    public const ROL_CLIENTE = 'cliente';

    protected $fillable = ['name', 'email', 'password', 'telefono', 'rol', 'activo', 'terminos_aceptados_en'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'terminos_aceptados_en' => 'datetime',
        ];
    }

    /** El correo se guarda siempre en minúsculas: el login no depende de mayúsculas. */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $valor) => mb_strtolower(trim($valor)));
    }

    public function esAdmin(): bool
    {
        return $this->rol === self::ROL_ADMIN;
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    public function accesos(): HasMany
    {
        return $this->hasMany(Acceso::class);
    }

    public function cambiosContrasena(): HasMany
    {
        return $this->hasMany(CambioContrasena::class);
    }

    public function codigosVerificacion(): HasMany
    {
        return $this->hasMany(CodigoVerificacion::class);
    }
}
