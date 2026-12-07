<?php

namespace App\Http\Requests;

use App\Models\Material;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MaterialRequest extends FormRequest
{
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
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.unique' => 'Ya existe un material con ese nombre en la categoría elegida.',
            'stock.prohibited' => 'El stock no se edita aquí: registra una entrada, salida o ajuste de inventario.',
        ];
    }
}
