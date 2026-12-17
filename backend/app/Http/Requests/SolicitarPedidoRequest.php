<?php

namespace App\Http\Requests;

use App\Support\Hoy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Solicitud de alquiler: traje, salida, prendas por talla, evento y fechas de recojo y devolución. */
class SolicitarPedidoRequest extends FormRequest
{
    public function rules(): array
    {
        return self::reglas();
    }

    /** Reglas de un alquiler. */
    public static function reglas(string $p = ''): array
    {
        return [
            $p.'vestimenta_id' => ['required', 'integer', Rule::exists('vestimentas', 'id')->where('activo', true)],
            $p.'salida' => ['required', 'integer', 'between:1,3'],
            $p.'tallas' => ['required', 'array'],
            $p.'tallas.*' => ['integer', 'min:0', 'max:500'],
            $p.'nombre_grupo' => ['nullable', 'string', 'max:120'],
            $p.'evento' => ['nullable', 'string', 'max:120'],
            $p.'evento_id' => ['nullable', 'integer', Rule::exists('eventos', 'id')->where('activo', true)],
            $p.'fecha_entrega' => ['required', 'date', 'after:'.Hoy::fecha()],
            $p.'fecha_devolucion' => ['required', 'date', 'after_or_equal:'.$p.'fecha_entrega'],
            $p.'notas_cliente' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function mensajes(string $p = ''): array
    {
        return [
            $p.'vestimenta_id.exists' => 'Este traje no está disponible.',
            $p.'salida.required' => 'Elige la salida del traje (1ra, 2da o 3ra).',
            $p.'tallas.required' => 'Indica cuántas prendas necesitas en cada talla.',
            $p.'fecha_entrega.required' => 'Elige el día que recoges los trajes.',
            $p.'fecha_entrega.after' => 'El recojo debe ser desde mañana.',
            $p.'fecha_devolucion.required' => 'Elige el día que devuelves los trajes.',
            $p.'fecha_devolucion.after_or_equal' => 'La devolución no puede ser antes del recojo.',
        ];
    }

    public function messages(): array
    {
        return self::mensajes();
    }
}
