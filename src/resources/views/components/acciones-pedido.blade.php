@props(['pedido', 'volver' => '/pedidos'])
@php
    $admin = auth()->user()->esAdmin();
    $siguiente = $admin ? $pedido->estado->accionAdmin() : null;
    $puedePagar = ! $admin && $pedido->estado === \App\Enums\EstadoPedido::Pendiente;
    $puedeCancelar = in_array($pedido->estado, [\App\Enums\EstadoPedido::Pendiente, \App\Enums\EstadoPedido::Pagado], true)
        || ($admin && $pedido->estado === \App\Enums\EstadoPedido::Procesando);
@endphp
@if ($siguiente || $puedePagar || $puedeCancelar)
    <div class="acciones">
        @if ($siguiente)
            <form method="POST" action="{{ route('pedidos.estado', $pedido->id) }}">
                @csrf
                <input type="hidden" name="estado" value="{{ $siguiente[0]->value }}">
                <input type="hidden" name="volver" value="{{ $volver }}">
                <button class="btn chico">{{ $siguiente[1] }}</button>
            </form>
        @endif
        @if ($puedePagar)
            <form method="POST" action="{{ route('pedidos.estado', $pedido->id) }}">
                @csrf
                <input type="hidden" name="estado" value="pagado">
                <input type="hidden" name="volver" value="{{ $volver }}">
                <button class="btn chico">Pagar</button>
            </form>
        @endif
        @if ($puedeCancelar)
            <form method="POST" action="{{ route('pedidos.estado', $pedido->id) }}" data-confirmar="¿Cancelar este pedido? Se devolverá el stock.">
                @csrf
                <input type="hidden" name="estado" value="cancelado">
                <input type="hidden" name="volver" value="{{ $volver }}">
                <button class="btn chico peligro">Cancelar</button>
            </form>
        @endif
    </div>
@endif
