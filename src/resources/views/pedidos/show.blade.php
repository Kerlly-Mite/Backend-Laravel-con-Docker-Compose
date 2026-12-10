@extends('layouts.app')
@section('titulo', $pedido->codigo)
@section('cabecera', $pedido->codigo)
@section('acciones')<x-estado :estado="$pedido->estado" />@endsection
@section('content')
    <div class="dos">
        <section class="tarjeta-panel">
            <h2>Detalle</h2>
            <p><small>Cliente</small><br>{{ $pedido->cliente->name }} · {{ $pedido->cliente->email }}</p>
            <p><small>Creado</small><br>{{ $pedido->created_at->format('d/m/Y H:i') }}</p>
            @if ($pedido->estado === \App\Enums\EstadoPedido::Pendiente && $pedido->vence_en)
                <p><small>El apartado vence</small><br>{{ $pedido->vence_en->format('d/m/Y H:i') }} ({{ $pedido->vence_en->diffForHumans() }})</p>
            @endif
            @if ($pedido->pagado_en)<p><small>Pagado</small><br>{{ $pedido->pagado_en->format('d/m/Y H:i') }}</p>@endif
            <x-acciones-pedido :pedido="$pedido" :volver="'/pedidos/'.$pedido->id" />
        </section>
        <section class="tarjeta-panel">
            <h2>Historial</h2>
            <ul class="linea-tiempo">
                @foreach ($pedido->eventos->reverse() as $e)
                    <li>
                        <x-estado :estado="\App\Enums\EstadoPedido::from($e->a)" />
                        <small>{{ $e->created_at->format('d/m/Y H:i') }} · {{ $e->usuario?->name ?? 'Sistema' }}</small>
                        @if ($e->nota)<br><small>{{ $e->nota }}</small>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    @if (! auth()->user()->esAdmin() && $pedido->estado === \App\Enums\EstadoPedido::Pendiente)
        <section class="tarjeta-panel pago-caja" id="pagar">
            <h2>Pagar con tarjeta</h2>
            <p class="muted" style="margin-top:0">Pasarela de pagos simulada: elige una tarjeta de prueba. No se cobra dinero real.</p>
            <form method="POST" action="{{ route('pedidos.pagar', $pedido->id) }}" class="pago-form">
                @csrf
                <div class="campo" style="flex:1;margin:0">
                    <label for="token_tarjeta">Tarjeta</label>
                    <select id="token_tarjeta" name="token_tarjeta" required>
                        @foreach (\App\Services\Pagos\PasarelaSimulada::tarjetasDePrueba() as $token => $etiqueta)
                            <option value="{{ $token }}">{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="btn" type="submit">Pagar ${{ number_format((float) $pedido->total, 2) }}</button>
            </form>
        </section>
    @endif

    @if ($pedido->pagos->isNotEmpty())
        <section class="tarjeta-panel">
            <h2>Pagos</h2>
            <div class="tabla-wrap"><table>
                <thead><tr><th>Fecha</th><th>Método</th><th>Tarjeta / referencia</th><th class="der">Monto</th><th>Resultado</th></tr></thead>
                <tbody>
                @foreach ($pedido->pagos as $pago)
                    <tr>
                        <td>{{ $pago->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $pago->metodo === 'caja' ? 'Caja' : 'Tarjeta' }}</td>
                        <td>{{ $pago->tarjeta ?? '—' }}<br><small>{{ $pago->referencia ?? $pago->mensaje }}</small></td>
                        <td class="der">${{ number_format((float) $pago->monto, 2) }}</td>
                        <td><span class="badge p-{{ $pago->estado }}">{{ ucfirst($pago->estado) }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </section>
    @endif

    <section class="tarjeta-panel">
        <h2>Libros del pedido</h2>
        <div class="tabla-wrap"><table>
            <thead><tr><th>Libro</th><th class="der">Cantidad</th><th class="der">Precio</th><th class="der">Subtotal</th></tr></thead>
            <tbody>
            @foreach ($pedido->items as $i)
                <tr><td>{{ $i->libro->titulo }}</td><td class="der">{{ $i->cantidad }}</td><td class="der">${{ number_format((float) $i->precio_unitario, 2) }}</td><td class="der">${{ number_format($i->subtotal(), 2) }}</td></tr>
            @endforeach
                <tr><td colspan="3" class="der"><strong>Total</strong></td><td class="der"><strong>${{ number_format((float) $pedido->total, 2) }}</strong></td></tr>
            </tbody>
        </table></div>
        <p style="margin:.9rem 0 0"><a href="{{ route('pedidos.index') }}">← Volver a {{ auth()->user()->esAdmin() ? 'pedidos' : 'mis pedidos' }}</a></p>
    </section>
@endsection
