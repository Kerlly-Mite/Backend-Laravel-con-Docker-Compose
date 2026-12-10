<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PagoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'monto' => (float) $this->monto,
            'metodo' => $this->metodo,
            'estado' => $this->estado,
            'tarjeta' => $this->tarjeta,
            'referencia' => $this->referencia,
            'mensaje' => $this->mensaje,
            'fecha' => $this->created_at?->toIso8601String(),
        ];
    }
}
