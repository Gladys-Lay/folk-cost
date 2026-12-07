<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodigoVerificacion extends Model
{
    protected $table = 'codigos_verificacion';

    public const MINUTOS_VIGENCIA = 15;
    public const MAX_INTENTOS = 5;

    protected $fillable = ['user_id', 'proposito', 'codigo', 'intentos', 'token_cambio', 'expira_en', 'verificado_en', 'usado_en'];

    protected $hidden = ['codigo', 'token_cambio'];

    protected function casts(): array
    {
        return [
            'expira_en' => 'datetime',
            'verificado_en' => 'datetime',
            'usado_en' => 'datetime',
            'intentos' => 'integer',
        ];
    }

    public function vigente(): bool
    {
        return $this->usado_en === null && $this->expira_en->isFuture() && $this->intentos < self::MAX_INTENTOS;
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
