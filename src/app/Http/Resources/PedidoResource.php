<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PedidoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'estado' => $this->estado->value,
            'estado_etiqueta' => $this->estado->etiqueta(),
            'total' => (float) $this->total,
            'vence_en' => $this->vence_en?->toIso8601String(),
            'creado_en' => $this->created_at?->toIso8601String(),
            'cliente' => $this->whenLoaded('cliente', fn () => [
                'id' => $this->cliente->id,
                'nombre' => $this->cliente->name,
                'email' => $this->cliente->email,
            ]),
            'items' => PedidoItemResource::collection($this->whenLoaded('items')),
            'pagos' => PagoResource::collection($this->whenLoaded('pagos')),
            'historial' => $this->whenLoaded('eventos', fn () => $this->eventos->map(fn ($e) => [
                'de' => $e->de,
                'a' => $e->a,
                'por' => $e->usuario?->name ?? 'Sistema',
                'nota' => $e->nota,
                'fecha' => $e->created_at?->toIso8601String(),
            ])),
        ];
    }
}
