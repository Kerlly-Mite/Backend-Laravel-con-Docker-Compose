<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LibroRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // el acceso lo controla el middleware rol:admin
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->precio)) {
            $this->merge(['precio' => str_replace(',', '.', $this->precio)]);
        }
    }

    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:200'],
            'autor' => ['required', 'string', 'max:120'],
            'isbn' => ['nullable', 'string', 'max:20'],
            'precio' => ['required', 'numeric', 'min:0.01', 'max:99999'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
