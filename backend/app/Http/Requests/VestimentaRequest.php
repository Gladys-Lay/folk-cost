<?php

namespace App\Http\Requests;

use App\Support\Hoy;
use App\Models\Vestimenta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class VestimentaRequest extends FormRequest
{
    /** El formulario llega como multipart (por la foto): "receta" viene como texto JSON y los booleanos como "1"/"0". */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('receta'))) {
            $this->merge(['receta' => json_decode($this->input('receta'), true) ?? 'invalido']);
        }
        if (is_string($this->input('precios_materiales'))) {
            $this->merge(['precios_materiales' => json_decode($this->input('precios_materiales'), true) ?? 'invalido']);
        }
        if (is_string($this->input('recargo_tallas'))) {
            $this->merge(['recargo_tallas' => json_decode($this->input('recargo_tallas'), true) ?? 'invalido']);
        }
        foreach (['oferta_hasta'] as $k) {
            if ($this->input($k) === '') {
                $this->merge([$k => null]);
            }
        }
        // Oferta vacía = sin oferta (la columna no acepta vacío)
        if ($this->has('oferta') && ($this->input('oferta') === '' || $this->input('oferta') === null)) {
            $this->merge(['oferta' => 0]);
        }
        if ($this->has('activo')) {
            $this->merge(['activo' => filter_var($this->input('activo'), FILTER_VALIDATE_BOOLEAN)]);
        }
    }

    public function rules(): array
    {
        return [
            'danza_id' => ['required', 'integer', 'exists:danzas,id'],
            'recargo_tallas' => ['nullable', 'array'],
            'recargo_tallas.*' => ['integer', 'min:0', 'max:1000'],
            'oferta' => ['nullable', 'integer', 'min:0', 'max:90'],
            'oferta_hasta' => ['nullable', 'date', 'after_or_equal:'.Hoy::fecha()],
            'nombre' => ['required', 'string', 'min:3', 'max:150'],
            'tipo' => ['required', Rule::in(Vestimenta::TIPOS)],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'complejidad' => ['required', Rule::in(Vestimenta::COMPLEJIDADES)],
            'costo_mano_obra' => ['required', 'numeric', 'min:0', 'max:100000'],
            'dias_confeccion' => ['required', 'integer', 'min:1', 'max:180'],
            'destacado' => ['nullable', 'boolean'],
            'precio_salida_1' => ['required', 'integer', 'min:1', 'max:100000'],
            'precio_salida_2' => ['required', 'integer', 'min:1', 'max:100000', 'lte:precio_salida_1'],
            'precio_salida_3' => ['required', 'integer', 'min:1', 'max:100000', 'lte:precio_salida_2'],
            'activo' => ['sometimes', 'boolean'],
            'imagen' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'quitar_imagen' => ['sometimes'],
            'receta' => ['required', 'array', 'min:1', 'max:30'],
            'receta.*.material_id' => ['required', 'integer', 'distinct', 'exists:materiales,id'],
            'receta.*.componente' => ['required', 'string', 'max:60'],
            'receta.*.cantidad' => ['required', 'integer', 'min:1', 'max:10000'],
            'receta.*.personalizable' => ['sometimes', 'boolean'],
            // Precios de material corregidos en la receta (id => precio); se guardan junto con el traje
            'precios_materiales' => ['sometimes', 'array', 'max:30'],
            'precios_materiales.*' => ['numeric', 'gt:0', 'max:100000'],
        ];
    }

    /** Las tallas con recargo deben ser de la categoría del traje (adultos S–XL, niños 4–14). */
    public function after(): array
    {
        return [function (Validator $v) {
            $recargos = $this->input('recargo_tallas');
            if (is_array($recargos) && $this->input('tipo')) {
                $otras = array_diff(array_map('strval', array_keys($recargos)), Vestimenta::tallasDe($this->input('tipo')));
                if ($otras) {
                    $v->errors()->add('recargo_tallas', 'La talla '.implode(', ', $otras).' no corresponde a la categoría del traje.');
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'precios_materiales.*.gt' => 'El precio del material debe ser mayor a 0.',
            'precios_materiales.*.numeric' => 'El precio del material debe ser un número.',
            'receta.*.cantidad.integer' => 'La cantidad debe ser un número entero, sin decimales.',
            'receta.*.cantidad.min' => 'La cantidad debe ser 1 o más.',
            'receta.required' => 'Agrega al menos un material a la vestimenta.',
            'receta.min' => 'Agrega al menos un material a la vestimenta.',
            'receta.array' => 'La lista de materiales no es válida.',
            'receta.*.material_id.distinct' => 'Un mismo material está repetido en la lista.',
            'imagen.max' => 'La foto no debe pesar más de 3 MB.',
            'precio_salida_2.lte' => 'La 2da salida no puede costar más que la 1ra.',
            'precio_salida_3.lte' => 'La 3ra salida no puede costar más que la 2da.',
            'precio_salida_1.integer' => 'Los precios se escriben en bolivianos enteros, sin centavos.',
            'precio_salida_2.integer' => 'Los precios se escriben en bolivianos enteros, sin centavos.',
            'precio_salida_3.integer' => 'Los precios se escriben en bolivianos enteros, sin centavos.',
            'recargo_tallas.*.integer' => 'El recargo de cada talla debe ser un número entero de bolivianos.',
            'oferta.max' => 'La oferta no puede pasar del 90 %.',
            'oferta_hasta.after_or_equal' => 'La oferta debe terminar hoy o después.',
        ];
    }

    public function attributes(): array
    {
        return [
            'receta.*.material_id' => 'material',
            'receta.*.componente' => 'componente',
            'receta.*.cantidad' => 'cantidad del material',
            'precio_salida_1' => 'precio de 1ra salida',
            'oferta' => 'oferta', 'oferta_hasta' => 'fin de la oferta',
            'precio_salida_2' => 'precio de 2da salida',
            'precio_salida_3' => 'precio de 3ra salida',
        ];
    }
}
