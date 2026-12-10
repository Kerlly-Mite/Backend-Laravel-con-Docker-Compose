<?php

namespace App\Services;

use App\Contracts\PasarelaPago;
use App\Enums\EstadoPedido;
use App\Exceptions\ReglaDeNegocio;
use App\Jobs\NotificarCambioPedido;
use App\Models\Libro;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\PedidoEvento;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Motor transaccional de pedidos. Toda la lógica compleja vive aquí (no en los controladores) y
 * se inyecta con el Service Container. Cada operación es atómica (DB::transaction) y bloquea las
 * filas implicadas con SELECT ... FOR UPDATE para evitar sobreventa bajo alta concurrencia.
 *
 * Flujo: validar inventario → reservar stock → crear pedido/ítems → registrar evento → cobrar con la
 * pasarela de pagos → avanzar estados → notificar (cola). Cada paso queda en la bitácora de auditoría.
 */
class PedidoService
{
    public function __construct(private PasarelaPago $pasarela, private Auditor $auditor)
    {
    }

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
            $this->auditor->registrar('pedido.creado', $pedido, [
                'pedido' => $pedido->codigo,
                'total' => (float) $pedido->total,
                'items' => $pedido->items->map(fn ($i) => ['libro_id' => $i->libro_id, 'cantidad' => $i->cantidad])->all(),
            ], $cliente->id);

            return $pedido;
        });

        NotificarCambioPedido::dispatch($pedido->id, EstadoPedido::Pendiente->value);

        return $pedido->load('items.libro', 'cliente', 'eventos.usuario', 'pagos');
    }

    /** Idempotente: pedir el estado que ya tiene el pedido devuelve el pedido sin cambios. */
    public function cambiarEstado(Pedido $pedido, EstadoPedido $nuevo, ?User $actor = null, ?string $nota = null, ?User $registradoPor = null): Pedido
    {
        $cambio = false;

        $pedido = DB::transaction(function () use ($pedido, $nuevo, $actor, $nota, $registradoPor, &$cambio) {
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
                $this->reembolsar($bloqueado, $actor);
            }

            // El administrador registra un pago recibido en caja (efectivo o transferencia).
            if ($nuevo === EstadoPedido::Pagado && ! $this->tienePagoAprobado($bloqueado)) {
                $pago = Pago::create([
                    'pedido_id' => $bloqueado->id, 'user_id' => $actor?->id, 'monto' => $bloqueado->total,
                    'metodo' => 'caja', 'estado' => 'aprobado', 'referencia' => 'CAJA-'.$bloqueado->id,
                    'mensaje' => 'Pago registrado en caja por el administrador.',
                ]);
                $this->auditor->registrar('pago.aprobado', $pago, ['pedido' => $bloqueado->codigo, 'monto' => (float) $pago->monto, 'metodo' => 'caja'], $actor?->id);
                $nota ??= 'Pago registrado en caja';
            }

            $campos = ['estado' => $nuevo];
            if ($nuevo === EstadoPedido::Pagado) {
                $campos['pagado_en'] = now();
            }
            if ($nuevo !== EstadoPedido::Pendiente) {
                $campos['vence_en'] = null;
            }
            $bloqueado->update($campos);
            $this->registrarEvento($bloqueado, $actual, $nuevo, $registradoPor ?? $actor, $nota);
            $this->auditor->registrar('pedido.estado', $bloqueado, [
                'pedido' => $bloqueado->codigo, 'de' => $actual->value, 'a' => $nuevo->value, 'nota' => $nota,
            ], ($registradoPor ?? $actor)?->id);
            $cambio = true;

            return $bloqueado;
        });

        if ($cambio) {
            NotificarCambioPedido::dispatch($pedido->id, $nuevo->value);
        }

        return $pedido->load('items.libro', 'cliente', 'eventos.usuario', 'pagos');
    }

    /**
     * Cobra el pedido con la pasarela de pagos (tarjeta). Si se aprueba, el pedido pasa a Pagado.
     * Bloquea el pedido para que dos clics o dos peticiones simultáneas no cobren dos veces.
     * Un pedido ya pagado no se vuelve a cobrar (idempotente). Un rechazo responde 402 y queda registrado.
     */
    public function pagar(Pedido $pedido, User $actor, string $tokenTarjeta): Pedido
    {
        $rechazo = null;

        $pedido = DB::transaction(function () use ($pedido, $actor, $tokenTarjeta, &$rechazo) {
            $bloqueado = Pedido::whereKey($pedido->id)->lockForUpdate()->firstOrFail();

            if (! $actor->esAdmin() && $bloqueado->user_id !== $actor->id) {
                throw new ReglaDeNegocio('Pedido no encontrado.', 404);
            }
            if ($bloqueado->estado === EstadoPedido::Pagado || $this->tienePagoAprobado($bloqueado)) {
                return $bloqueado; // ya pagado: no se cobra otra vez
            }
            if ($bloqueado->estado !== EstadoPedido::Pendiente) {
                throw new ReglaDeNegocio("Solo se pagan pedidos pendientes (este está {$bloqueado->estado->etiqueta()}).", 409);
            }
            if ($bloqueado->vence_en && $bloqueado->vence_en->isPast()) {
                throw new ReglaDeNegocio('El apartado ya venció; haz un pedido nuevo.', 409);
            }

            $resultado = $this->pasarela->cobrar((float) $bloqueado->total, $tokenTarjeta, "Pedido {$bloqueado->codigo}");

            $pago = Pago::create([
                'pedido_id' => $bloqueado->id, 'user_id' => $actor->id, 'monto' => $bloqueado->total,
                'metodo' => 'tarjeta', 'estado' => $resultado->aprobado ? 'aprobado' : 'rechazado',
                'referencia' => $resultado->referencia, 'tarjeta' => $resultado->tarjeta, 'mensaje' => $resultado->mensaje,
            ]);
            $this->auditor->registrar($resultado->aprobado ? 'pago.aprobado' : 'pago.rechazado', $pago, [
                'pedido' => $bloqueado->codigo, 'monto' => (float) $pago->monto, 'tarjeta' => $resultado->tarjeta,
                'referencia' => $resultado->referencia, 'mensaje' => $resultado->mensaje,
            ], $actor->id);

            if (! $resultado->aprobado) {
                $rechazo = $resultado->mensaje;

                return $bloqueado;
            }

            return $this->cambiarEstado($bloqueado, EstadoPedido::Pagado, null, "Pago con {$resultado->tarjeta} · ref. {$resultado->referencia}", $actor);
        });

        // El intento rechazado ya quedó guardado (la transacción se confirmó); ahora se informa el error.
        if ($rechazo !== null) {
            throw new ReglaDeNegocio("Pago rechazado: {$rechazo}", 402);
        }

        return $pedido->load('items.libro', 'cliente', 'eventos.usuario', 'pagos');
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
        if ($nuevo === EstadoPedido::Pagado) {
            throw new ReglaDeNegocio('Para pagar usa el pago con tarjeta (POST /api/pedidos/{id}/pago).', 403);
        }
        $permitido = $nuevo === EstadoPedido::Cancelado && in_array($pedido->estado, [EstadoPedido::Pendiente, EstadoPedido::Pagado], true);
        if (! $permitido) {
            throw new ReglaDeNegocio('Esa transición solo la puede hacer el administrador de la librería.', 403);
        }
    }

    /** Al cancelar un pedido ya cobrado, el pago se marca como reembolsado (devolución simulada). */
    private function reembolsar(Pedido $pedido, ?User $actor): void
    {
        foreach (Pago::where('pedido_id', $pedido->id)->where('estado', 'aprobado')->get() as $pago) {
            $pago->update(['estado' => 'reembolsado', 'mensaje' => 'Reembolsado al cancelar el pedido.']);
            $this->auditor->registrar('pago.reembolsado', $pago, ['pedido' => $pedido->codigo, 'monto' => (float) $pago->monto], $actor?->id);
        }
    }

    private function tienePagoAprobado(Pedido $pedido): bool
    {
        return Pago::where('pedido_id', $pedido->id)->where('estado', 'aprobado')->exists();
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
