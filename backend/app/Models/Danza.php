<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Danza extends Model
{
    protected $table = 'danzas';

    protected $fillable = ['nombre', 'region', 'descripcion'];

    public function vestimentas(): HasMany
    {
        return $this->hasMany(Vestimenta::class);
    }
}
