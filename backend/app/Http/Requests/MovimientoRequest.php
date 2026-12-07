<?php

namespace App\Http\Requests;

use App\Models\MovimientoInventario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MovimientoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::in(MovimientoInventario::TIPOS)],
            // En un ajuste, la cantidad es el stock contado físicamente (puede ser 0).
            'cantidad' => ['required', 'numeric', $this->input('tipo') === 'ajuste' ? 'min:0' : 'gt:0', 'max:1000000'],
            'motivo' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
