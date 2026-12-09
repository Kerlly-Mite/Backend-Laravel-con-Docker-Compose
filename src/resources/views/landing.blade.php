@extends('layouts.guest')
@section('titulo', 'Elige tu librería')
@section('content')
    <div class="caja ancha">
        <h1 style="font-size:1.4rem">Elige tu librería</h1>
        <p class="muted" style="margin:.3rem 0 0">Cada librería tiene su propio catálogo, clientes y pedidos, aislados entre sí.</p>
        <div class="librerias">
            @forelse ($tenants as $t)
                <a class="libreria" href="{{ $t->url(request(), '/login') }}">
                    <strong>{{ $t->name }}</strong><br>
                    <small>{{ $t->slug }}.{{ config('tenancy.dominio_base') }}</small>
                </a>
            @empty
                <p class="muted">Todavía no hay librerías registradas.</p>
            @endforelse
        </div>
    </div>
@endsection
