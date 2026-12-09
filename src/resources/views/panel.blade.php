@extends('layouts.app')
@php $admin = auth()->user()->esAdmin(); @endphp
@section('titulo', 'Panel')
@section('cabecera', $admin ? 'Panel de la librería' : 'Mi panel')
@section('content')
    <div class="kpis">
        <div class="kpi"><span>{{ $admin ? 'Ingresos confirmados' : 'Total en mis compras' }}</span><strong>${{ number_format($ingresos, 2) }}</strong></div>
        <div class="kpi"><span>Pedidos en curso</span><strong>{{ $enCurso }}</strong></div>
        @if ($admin)
            <div class="kpi"><span>Apartados que vencen en 24 h</span><strong>{{ $porVencer }}</strong></div>
            <div class="kpi"><span>Libros con stock bajo</span><strong>{{ $stockBajo->count() }}</strong></div>
        @else
            <div class="kpi"><span>Por pagar (apartados)</span><strong>{{ $pendientes }}</strong></div>
            <div class="kpi"><span>Entregados</span><strong>{{ $entregados }}</strong></div>
        @endif
    </div>

    @if ($admin)
        <div class="dos">
            <section class="tarjeta-panel">
                <h2>Pedidos por estado</h2>
                <div class="tabla-wrap"><table>
                    <thead><tr><th>Estado</th><th class="der">Pedidos</th><th class="der">Importe</th></tr></thead>
                    <tbody>
                    @foreach (\App\Enums\EstadoPedido::cases() as $e)
                        @php $fila = $porEstado->get($e->value); @endphp
                        <tr><td><x-estado :estado="$e" /></td><td class="der">{{ $fila->n ?? 0 }}</td><td class="der">${{ number_format((float) ($fila->importe ?? 0), 2) }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </section>
            <section class="tarjeta-panel">
                <h2>Stock bajo (3 o menos)</h2>
                <div class="tabla-wrap"><table>
                    <thead><tr><th>Libro</th><th class="der">Stock</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($stockBajo as $l)
                        <tr><td>{{ $l->titulo }}</td><td class="der">{{ $l->stock }}</td><td class="der"><a href="{{ route('libros.edit', $l->id) }}">Reponer</a></td></tr>
                    @empty
                        <tr><td colspan="3" class="vacio">Todo el catálogo tiene stock suficiente.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </section>
        </div>
    @endif

    <section class="tarjeta-panel">
        <h2>{{ $admin ? 'Pedidos recientes' : 'Mis últimos pedidos' }}</h2>
        <div class="tabla-wrap"><table>
            <thead><tr><th>Pedido</th>@if ($admin)<th>Cliente</th>@endif<th>Libros</th><th class="der">Total</th><th>Estado</th></tr></thead>
            <tbody>
            @forelse ($recientes as $p)
                <tr>
                    <td><a href="{{ route('pedidos.show', $p->id) }}">{{ $p->codigo }}</a><br><small>{{ $p->created_at->format('d/m/Y H:i') }}</small></td>
                    @if ($admin)<td>{{ $p->cliente->name }}</td>@endif
                    <td>@foreach ($p->items as $i){{ $i->cantidad }} × {{ $i->libro->titulo }}@if (! $loop->last)<br>@endif @endforeach</td>
                    <td class="der">${{ number_format((float) $p->total, 2) }}</td>
                    <td><x-estado :estado="$p->estado" /></td>
                </tr>
            @empty
                <tr><td colspan="5" class="vacio">Todavía no hay pedidos. {{ $admin ? '' : 'Aparta tu primer libro desde el catálogo.' }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <p style="margin:.9rem 0 0"><a href="{{ route('pedidos.index') }}">Ver {{ $admin ? 'el tablero completo' : 'todos mis pedidos' }} →</a></p>
    </section>
@endsection
