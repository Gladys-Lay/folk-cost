<?php

namespace App\Http\Requests;

use App\Support\Hoy;
use App\Models\Pago;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PagoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'tipo' => ['nullable', Rule::in(array_keys(Pago::TIPOS))],
            'monto' => ['required', 'integer', 'min:1', 'max:1000000'],
            'metodo' => ['required', Rule::in(Pago::METODOS)],
            'referencia' => ['nullable', 'string', 'max:60', Rule::requiredIf(in_array($this->input('metodo'), ['transferencia', 'qr'], true))],
            'fecha_pago' => ['required', 'date', 'before_or_equal:'.Hoy::fecha()],
        ];
    }

    public function messages(): array
    {
        return [
            'referencia.required' => 'Para transferencias y pagos QR indica el número de comprobante.',
            'fecha_pago.before_or_equal' => 'La fecha de pago no puede ser futura.',
            'monto.integer' => 'El monto debe ser un número entero de bolivianos, sin centavos.',
        ];
    }
}
