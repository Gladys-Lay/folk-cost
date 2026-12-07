<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DanzaRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:3', 'max:80', Rule::unique('danzas')->ignore($this->route('danza'))],
            'region' => ['nullable', 'string', 'max:80'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
