<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditoriaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fecha' => $this->created_at?->toIso8601String(),
            'accion' => $this->accion,
            'descripcion' => $this->descripcion(),
            'usuario' => $this->usuario?->name,
            'entidad' => $this->entidad,
            'entidad_id' => $this->entidad_id,
            'detalle' => $this->detalle,
            'ip' => $this->ip,
        ];
    }
}
