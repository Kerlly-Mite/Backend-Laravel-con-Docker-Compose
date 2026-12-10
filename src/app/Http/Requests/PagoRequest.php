<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PagoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // quién puede pagar qué pedido lo decide PedidoService::pagar
    }

    public function rules(): array
    {
        return [
            // Token que entrega el formulario seguro de la pasarela (nunca el número de tarjeta).
            'token_tarjeta' => ['required', 'string', 'max:60'],
        ];
    }

    public function messages(): array
    {
        return ['token_tarjeta.required' => 'Elige la tarjeta con la que vas a pagar.'];
    }
}
