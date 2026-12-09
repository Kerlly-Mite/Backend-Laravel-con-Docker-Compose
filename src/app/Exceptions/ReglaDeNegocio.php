<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use RuntimeException;

/** Error de negocio esperado (stock insuficiente, transición inválida...). Se muestra como JSON o como aviso. */
class ReglaDeNegocio extends RuntimeException
{
    public function __construct(string $mensaje, public int $estado = 409)
    {
        parent::__construct($mensaje);
    }

    public function render(Request $request)
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], $this->estado);
        }

        return back()->with('error', $this->getMessage())->withInput();
    }
}
