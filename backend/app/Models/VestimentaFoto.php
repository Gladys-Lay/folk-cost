<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VestimentaFoto extends Model
{
    protected $table = 'vestimenta_fotos';

    protected $fillable = ['vestimenta_id', 'archivo', 'orden'];

    protected $hidden = ['archivo'];

    protected $appends = ['url'];

    public function getUrlAttribute(): string
    {
        return url('imagenes/'.$this->archivo);
    }
}
