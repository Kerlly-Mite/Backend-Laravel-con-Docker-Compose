@extends('layouts.app')
@php $admin = auth()->user()->esAdmin(); @endphp
@section('titulo', 'Catálogo')
@section('cabecera', 'Catálogo')
@section('content')
    @if ($admin)
        <details class="tarjeta-panel nuevo" {{ $errors->any() ? 'open' : '' }}>
            <summary>+ Agregar libro al catálogo</summary>
            <form method="POST" action="{{ route('libros.store') }}" style="margin-top:1rem">
                @csrf
                <div class="rejilla2">
                    <x-campo name="titulo" label="Título *" :required="true" />
                    <x-campo name="autor" label="Autor *" :required="true" />
                </div>
                <div class="rejilla3">
                    <x-campo name="isbn" label="ISBN" />
                    <x-campo name="precio" label="Precio (USD) *" inputmode="decimal" :required="true" />
                    <x-campo name="stock" label="Stock *" inputmode="numeric" :required="true" />
                </div>
                <div style="text-align:right"><button class="btn" type="submit">Guardar libro</button></div>
            </form>
        </details>
    @endif

    <form method="GET" action="{{ route('libros.index') }}" class="barra">
        <input type="search" name="q" value="{{ $q }}" placeholder="Buscar por título…" aria-label="Buscar libro">
        <button class="btn sec" type="submit">Buscar</button>
    </form>

    <div class="libros">
        @forelse ($libros as $libro)
            <article class="libro">
                @php $tono = 155 + crc32($libro->titulo) % 45; @endphp
                <div class="portada" style="background: linear-gradient(135deg, hsl({{ $tono }}, 62%, 88%), hsl({{ $tono + 25 }}, 68%, 86%))">{{ mb_strtoupper(mb_substr($libro->titulo, 0, 2)) }}</div>
                <div class="libro-cuerpo">
                    <h3>{{ $libro->titulo }}</h3>
                    <small>{{ $libro->autor }}</small>
                    <span class="precio">${{ number_format((float) $libro->precio, 2) }}</span>
                    <span class="stock {{ $libro->stock === 0 ? 'cero' : ($libro->stock <= 3 ? 'bajo' : '') }}">
                        {{ $libro->stock === 0 ? 'Agotado' : $libro->stock.' disponibles' }}
                    </span>
                    @if ($admin)
                        <div class="acciones"><a class="btn sec chico" href="{{ route('libros.edit', $libro->id) }}">Editar</a></div>
                    @else
                        <form method="POST" action="{{ route('libros.apartar', $libro->id) }}">
                            @csrf
                            <input type="number" name="cantidad" min="1" max="20" value="1" aria-label="Cantidad">
                            <button class="btn chico" type="submit" @disabled($libro->stock < 1)>Apartar</button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <p class="vacio" style="grid-column:1/-1">No hay libros que coincidan con tu búsqueda.</p>
        @endforelse
    </div>

    @if ($libros->lastPage() > 1)
        <div class="paginacion">
            @if ($libros->onFirstPage()) <span class="muted">← Anterior</span> @else <a href="{{ $libros->previousPageUrl() }}">← Anterior</a> @endif
            <small>Página {{ $libros->currentPage() }} de {{ $libros->lastPage() }}</small>
            @if ($libros->hasMorePages()) <a href="{{ $libros->nextPageUrl() }}">Siguiente →</a> @else <span class="muted">Siguiente →</span> @endif
        </div>
    @endif
@endsection
