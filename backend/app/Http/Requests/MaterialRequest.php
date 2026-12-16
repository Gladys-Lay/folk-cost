<?php

namespace App\Http\Requests;

use App\Models\Material;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MaterialRequest extends FormRequest
{
    public function validated($key = null, $default = null): mixed
    {
        $datos = parent::validated($key, $default);
        if ($key === null && is_array($datos) && $this->input('categoria') !== 'Tela' && array_key_exists('colores', $datos)) {
            $datos['colores'] = null;
        }

        return $datos;
    }

    public function rules(): array
    {
        $creando = $this->isMethod('post');

        return [
            'nombre' => ['required', 'string', 'min:2', 'max:120',
                Rule::unique('materiales')->where('categoria', $this->input('categoria'))->ignore($this->route('material'))],
            'categoria' => ['required', Rule::in(Material::CATEGORIAS)],
            'unidad' => ['required', Rule::in(Material::UNIDADES)],
            'precio_unitario' => ['required', 'numeric', 'gt:0', 'max:100000'],
            // El stock inicial solo se indica al crear; después cambia con movimientos de inventario.
            'stock' => [$creando ? 'required' : 'prohibited', 'numeric', 'min:0', 'max:1000000'],
            'stock_minimo' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'activo' => ['sometimes', 'boolean'],
            // «¿Cuánto queda?» al editar: se guarda como ajuste en el kardex
            'stock_contado' => [$creando ? 'prohibited' : 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'motivo_ajuste' => ['nullable', 'string', 'max:255'],
            // Tonos en que el taller consigue la tela (null = todos). Solo para telas.
            'colores' => ['sometimes', 'nullable', 'array'],
            'colores.*' => ['string', Rule::in(array_column(config('folkcost.tonos'), 'id'))],
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.unique' => 'Ya existe un material con ese nombre en la categoría elegida.',
            'colores.*.in' => 'Elige tonos de la lista.',
            'stock.prohibited' => 'El stock no se edita aquí: registra una entrada, salida o ajuste de inventario.',
        ];
    }
}
