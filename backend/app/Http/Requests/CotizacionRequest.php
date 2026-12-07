<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Solicitud de confección (cotización): traje, prendas por talla, materiales, grupo y fecha requerida. */
class CotizacionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'vestimenta_id' => ['required', 'integer', Rule::exists('vestimentas', 'id')->where('activo', true)],
            'tallas' => ['required', 'array'],
            'tallas.*' => ['integer', 'min:0', 'max:1000'],
            'elecciones' => ['nullable', 'array'],
            'elecciones.*' => ['integer'],
            'nombre_grupo' => ['nullable', 'string', 'max:120'],
            'evento' => ['nullable', 'string', 'max:120'],
            'fecha_requerida' => ['required', 'date', 'after:today'],
            'notas_cliente' => ['nullable', 'string', 'max:1500'],
        ];
    }

    public function messages(): array
    {
        return [
            'vestimenta_id.required' => 'Elige el traje que quieres confeccionar.',
            'vestimenta_id.exists' => 'Este traje no está disponible.',
            'tallas.required' => 'Indica cuántas prendas necesitas en cada talla.',
            'fecha_requerida.required' => 'Indica para qué fecha necesitas los trajes.',
            'fecha_requerida.after' => 'La fecha debe ser posterior a hoy.',
        ];
    }

    public function attributes(): array
    {
        return ['nombre_grupo' => 'nombre del grupo', 'fecha_requerida' => 'fecha requerida'];
    }
}
