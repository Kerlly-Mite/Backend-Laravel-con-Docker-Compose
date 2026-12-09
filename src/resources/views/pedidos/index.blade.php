@extends('layouts.app')
@php $admin = auth()->user()->esAdmin(); @endphp
@section('titulo', $admin ? 'Pedidos' : 'Mis pedidos')
@section('cabecera', $admin ? 'Tablero de pedidos' : 'Mis pedidos')
@if ($admin)
    @section('acciones')
        <form method="POST" action="{{ route('pedidos.expirar') }}">@csrf<button class="btn sec chico" type="submit">Liberar apartados vencidos</button></form>
    @endsection
@endif
@section('content')
    @if ($admin)
        <div class="tablero">
            @foreach ($columnas as $col)
                @php $lista = $grupos->get($col->value, collect()); @endphp
                <section class="col">
                    <h3><span>{{ $col->etiqueta() }}</span><b>{{ $lista->count() }}</b></h3>
                    @forelse ($lista as $p)
                        <article class="pedido-card">
                            <div class="fila"><a href="{{ route('pedidos.show', $p->id) }}"><strong>{{ $p->codigo }}</strong></a><small>{{ $p->cliente->name }}</small></div>
                            <ul>@foreach ($p->items as $i)<li>{{ $i->cantidad }} × {{ $i->libro->titulo }}</li>@endforeach</ul>
                            <div class="fila"><strong>${{ number_format((float) $p->total, 2) }}</strong>
                                @if ($p->estado === \App\Enums\EstadoPedido::Pendiente && $p->vence_en)<small>vence {{ $p->vence_en->diffForHumans() }}</small>@endif
                            </div>
                            <x-acciones-pedido :pedido="$p" volver="/pedidos" />
                        </article>
                    @empty
                        <p class="vacio">Sin pedidos</p>
                    @endforelse
                </section>
            @endforeach
        </div>

        <section class="tarjeta-panel" style="margin-top:1.1rem">
            <h2>Cancelados (incluye apartados vencidos)</h2>
            <div class="tabla-wrap"><table>
                <thead><tr><th>Pedido</th><th>Cliente</th><th class="der">Total</th><th>Fecha</th></tr></thead>
                <tbody>
                @forelse ($cancelados as $p)
                    <tr><td><a href="{{ route('pedidos.show', $p->id) }}">{{ $p->codigo }}</a></td><td>{{ $p->cliente->name }}</td><td class="der">${{ number_format((float) $p->total, 2) }}</td><td>{{ $p->updated_at->format('d/m/Y H:i') }}</td></tr>
                @empty
                    <tr><td colspan="4" class="vacio">No hay pedidos cancelados.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>
    @else
        <section class="tarjeta-panel">
            <div class="tabla-wrap"><table>
                <thead><tr><th>Pedido</th><th>Libros</th><th class="der">Total</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @forelse ($pedidos as $p)
                    <tr>
                        <td><a href="{{ route('pedidos.show', $p->id) }}">{{ $p->codigo }}</a><br><small>{{ $p->created_at->format('d/m/Y H:i') }}</small></td>
                        <td>@foreach ($p->items as $i){{ $i->cantidad }} × {{ $i->libro->titulo }}@if (! $loop->last)<br>@endif @endforeach</td>
                        <td class="der">${{ number_format((float) $p->total, 2) }}</td>
                        <td><x-estado :estado="$p->estado" />@if ($p->estado === \App\Enums\EstadoPedido::Pendiente && $p->vence_en)<br><small>vence {{ $p->vence_en->diffForHumans() }}</small>@endif</td>
                        <td><x-acciones-pedido :pedido="$p" volver="/pedidos" /></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="vacio">Todavía no tienes pedidos. <a href="{{ route('libros.index') }}">Ir al catálogo</a></td></tr>
                @endforelse
                </tbody>
            </table></div>
        </section>
    @endif
@endsection
