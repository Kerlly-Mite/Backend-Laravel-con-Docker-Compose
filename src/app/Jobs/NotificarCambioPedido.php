<?php

namespace App\Jobs;

use App\Mail\PedidoActualizado;
use App\Models\Pedido;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;

/**
 * Notificación asíncrona al cliente (cola en Redis, `QUEUE_CONNECTION=redis`): la respuesta HTTP no espera al envío del correo.
 * Un worker (`php artisan queue:work`) lo procesa en segundo plano, con reintentos.
 */
class NotificarCambioPedido implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public int $pedidoId, public string $estado)
    {
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(): void
    {
        // En el worker no hay tenant: se consulta sin el scope global.
        $pedido = Pedido::withoutGlobalScopes()->with(['cliente', 'items.libro'])->find($this->pedidoId);

        if (! $pedido || ! $pedido->cliente) {
            return;
        }

        Mail::to($pedido->cliente->email)->send(new PedidoActualizado($pedido, $this->estado));
    }
}
