@extends('layouts.app')
@section('titulo', 'Auditoría')
@section('cabecera', 'Auditoría')
@section('content')
    <form method="GET" action="{{ route('auditoria.index') }}" class="barra">
        <select name="accion" aria-label="Filtrar por tipo de acción" style="max-width:280px">
            @foreach ($filtros as $valor => $texto)
                <option value="{{ $valor }}" @selected($filtro === $valor)>{{ $texto }}</option>
            @endforeach
        </select>
        <button class="btn sec" type="submit">Filtrar</button>
    </form>

    <section class="tarjeta-panel">
        <p class="muted" style="margin-top:0">Bitácora de la librería: quién hizo cada acción, sobre qué registro, desde qué IP y cuándo. Los registros no se pueden editar ni borrar desde el sistema.</p>
        <div class="tabla-wrap"><table>
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Detalle</th><th>IP</th></tr></thead>
            <tbody>
            @forelse ($registros as $r)
                @php $d = $r->detalle ?? []; @endphp
                <tr>
                    <td style="white-space:nowrap">{{ $r->created_at->format('d/m/Y H:i:s') }}</td>
                    <td>{{ $r->usuario?->name ?? ($r->accion === 'login.fallido' ? '—' : 'Sistema') }}</td>
                    <td><span class="badge a-{{ \Illuminate\Support\Str::before($r->accion, '.') }}">{{ $r->descripcion() }}</span></td>
                    <td class="detalle-aud">
                        @if (isset($d['pedido']))<strong>{{ $d['pedido'] }}</strong>@endif
                        @if (isset($d['titulo']))<strong>{{ $d['titulo'] }}</strong>@endif
                        @if (isset($d['de'], $d['a'])) · {{ $d['de'] }} → {{ $d['a'] }}@endif
                        @if (isset($d['monto'])) · ${{ number_format((float) $d['monto'], 2) }}@endif
                        @if (isset($d['tarjeta'])) · {{ $d['tarjeta'] }}@endif
                        @if (isset($d['metodo'])) · {{ $d['metodo'] }}@endif
                        @if (isset($d['email'])) {{ $d['email'] }}@endif
                        @if (isset($d['canal'])) <small>({{ $d['canal'] }})</small>@endif
                        @if (isset($d['cambios']))
                            @foreach ($d['cambios'] as $campo => $c)
                                <br><small>{{ $campo }}: {{ $c['antes'] ?? '—' }} → {{ $c['despues'] ?? '—' }}</small>
                            @endforeach
                        @endif
                        @if (! empty($d['nota']))<br><small>{{ $d['nota'] }}</small>@endif
                        @if (isset($d['mensaje']) && ! isset($d['referencia']))<br><small>{{ $d['mensaje'] }}</small>@endif
                    </td>
                    <td><small>{{ $r->ip ?? '—' }}</small></td>
                </tr>
            @empty
                <tr><td colspan="5" class="vacio">Todavía no hay registros para este filtro.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>

    @if ($registros->lastPage() > 1)
        <div class="paginacion">
            @if ($registros->onFirstPage()) <span class="muted">← Anteriores</span> @else <a href="{{ $registros->previousPageUrl() }}">← Más recientes</a> @endif
            <small>Página {{ $registros->currentPage() }} de {{ $registros->lastPage() }}</small>
            @if ($registros->hasMorePages()) <a href="{{ $registros->nextPageUrl() }}">Más antiguos →</a> @else <span class="muted">Más antiguos →</span> @endif
        </div>
    @endif
@endsection
