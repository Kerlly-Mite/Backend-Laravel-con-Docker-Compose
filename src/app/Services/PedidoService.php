<?php

namespace App\Services;

use App\Enums\EstadoPedido;
use App\Exceptions\ReglaDeNegocio;
use App\Jobs\NotificarCambioPedido;
use App\Models\Libro;
use App\Models\Pedido;
use App\Models\PedidoEvento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Motor transaccional de pedidos. Toda la lógica compleja vive aquí (no en los controladores) y
 * se inyecta con el Service Container. Cada operación es atómica (DB::transaction) y bloquea las
 * filas implicadas con SELECT ... FOR UPDATE para evitar sobreventa bajo alta concurrencia.
 *
 * Flujo: validar inventario → reservar stock → crear pedido/ítems → registrar evento → notificar (cola).
 */
class PedidoService
{
    /**
     * @param  array<int, array{libro_id: int|string, cantidad: int|string}>  $items
     */
    public function crear(User $cliente, array $items): Pedido
    {
        $cantidades = [];
        foreach ($items as $item) {
            $id = (int) $item['libro_id'];
            $cantidades[$id] = ($cantidades[$id] ?? 0) + (int) $item['cantidad'];
        }
        ksort($cantidades);

        $pedido = DB::transaction(function () use ($cliente, $cantidades) {
            // Bloqueo ordenado por id: evita sobreventa y bloqueos cruzados (deadlocks).
            $libros = Libro::whereIn('id', array_keys($cantidades))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($libros->count() !== count($cantidades)) {
                throw new ReglaDeNegocio('Algún libro del pedido no existe en esta librería.', 404);
            }

            $pedido = Pedido::create([
                'user_id' => $cliente->id,
                'estado' => EstadoPedido::Pendiente,
                'total' => 0,
                'vence_en' => now()->addHours((float) config('libroflow.apartado_horas')),
            ]);

            $total = 0.0;
            foreach ($cantidades as $libroId => $cantidad) {
                $libro = $libros[$libroId];
                if ($libro->stock < $cantidad) {
                    throw new ReglaDeNegocio("Stock insuficiente de «{$libro->titulo}» (quedan {$libro->stock}).", 409);
                }
                $libro->decrement('stock', $cantidad); // el apartado reserva el stock
                $pedido->items()->create([
                    'libro_id' => $libro->id,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $libro->precio,
                ]);
                $total += (float) $libro->precio * $cantidad;
            }

            $pedido->update(['total' => round($total, 2)]);
            $this->registrarEvento($pedido, null, EstadoPedido::Pendiente, $cliente, 'Apartado creado');

            return $pedido;
        });

        NotificarCambioPedido::dispatch($pedido->id, EstadoPedido::Pendiente->value);

        return $pedido->load('items.libro', 'cliente', 'eventos.usuario');
    }

    /** Idempotente: pedir el estado que ya tiene el pedido devuelve el pedido sin cambios. */
    public function cambiarEstado(Pedido $pedido, EstadoPedido $nuevo, ?User $actor = null, ?string $nota = null): Pedido
    {
        $cambio = false;

        $pedido = DB::transaction(function () use ($pedido, $nuevo, $actor, $nota, &$cambio) {
            $bloqueado = Pedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();
            $actual = $bloqueado->estado;

            if ($actual === $nuevo) {
                return $bloqueado;
            }

            $this->autorizar($actor, $bloqueado, $nuevo);

            if (! $actual->puedePasarA($nuevo)) {
                $permitidas = implode(', ', array_map(fn ($e) => $e->etiqueta(), $actual->siguientes())) ?: 'ninguna';
                throw new ReglaDeNegocio("No se puede pasar de {$actual->etiqueta()} a {$nuevo->etiqueta()}. Permitidas: {$permitidas}.", 409);
            }

            // "Procesamiento de pago" simulado: confirmar un apartado vencido no es válido.
            if ($nuevo === EstadoPedido::Pagado && $bloqueado->vence_en && $bloqueado->vence_en->isPast()) {
                throw new ReglaDeNegocio('El apartado ya venció; haz un pedido nuevo.', 409);
            }

            if ($nuevo->liberaStock()) {
                $this->devolverStock($bloqueado);
            }

            $campos = ['estado' => $nuevo];
            if ($nuevo === EstadoPedido::Pagado) {
                $campos['pagado_en'] = now();
            }
            if ($nuevo !== EstadoPedido::Pendiente) {
                $campos['vence_en'] = null;
            }
            $bloqueado->update($campos);
            $this->registrarEvento($bloqueado, $actual, $nuevo, $actor, $nota);
            $cambio = true;

            return $bloqueado;
        });

        if ($cambio) {
            NotificarCambioPedido::dispatch($pedido->id, $nuevo->value);
        }

        return $pedido->load('items.libro', 'cliente', 'eventos.usuario');
    }

    /** Cancela los apartados vencidos del tenant actual y libera su stock. */
    public function expirarVencidos(): int
    {
        $ids = Pedido::where('estado', EstadoPedido::Pendiente->value)
            ->where('vence_en', '<=', now())
            ->pluck('id');

        $total = 0;
        foreach ($ids as $id) {
            try {
                $this->cambiarEstado(Pedido::findOrFail($id), EstadoPedido::Cancelado, null, 'Apartado vencido: pasó el plazo sin pago');
                $total++;
            } catch (ReglaDeNegocio) {
                // otro proceso ya lo movió; se ignora
            }
        }

        return $total;
    }

    /** RBAC de negocio: el cliente solo puede pagar o cancelar (antes de procesar) sus propios pedidos. */
    private function autorizar(?User $actor, Pedido $pedido, EstadoPedido $nuevo): void
    {
        if ($actor === null || $actor->esAdmin()) {
            return;
        }
        if ($pedido->user_id !== $actor->id) {
            throw new ReglaDeNegocio('Pedido no encontrado.', 404);
        }
        $permitido = $nuevo === EstadoPedido::Pagado
            || ($nuevo === EstadoPedido::Cancelado && in_array($pedido->estado, [EstadoPedido::Pendiente, EstadoPedido::Pagado], true));
        if (! $permitido) {
            throw new ReglaDeNegocio('Esa transición solo la puede hacer el administrador de la librería.', 403);
        }
    }

    private function devolverStock(Pedido $pedido): void
    {
        $pedido->loadMissing('items');
        $ids = $pedido->items->pluck('libro_id')->unique()->sort()->values()->all();
        $libros = Libro::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($pedido->items as $item) {
            $libros->get($item->libro_id)?->increment('stock', $item->cantidad);
        }
    }

    private function registrarEvento(Pedido $pedido, ?EstadoPedido $de, EstadoPedido $a, ?User $actor, ?string $nota): void
    {
        PedidoEvento::create([
            'pedido_id' => $pedido->id,
            'user_id' => $actor?->id,
            'de' => $de?->value,
            'a' => $a->value,
            'nota' => $nota,
        ]);
    }
}
