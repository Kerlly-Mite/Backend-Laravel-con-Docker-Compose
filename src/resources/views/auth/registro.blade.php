@extends('layouts.guest')
@section('titulo', 'Crear cuenta')
@section('content')
    @php $tenant = app(\App\Tenancy\TenantManager::class)->tenant(); @endphp
    <div class="caja">
        <h1 style="font-size:1.35rem">Crear cuenta</h1>
        <p class="muted" style="margin:.3rem 0 1.1rem">{{ $tenant->name }}</p>
        <form method="POST" action="{{ route('registro') }}">
            @csrf
            <x-campo name="name" label="Nombre" autocomplete="name" :required="true" :autofocus="true" />
            <x-campo name="email" label="Correo electrónico" type="email" autocomplete="email" :required="true" />
            <x-campo name="password" label="Contraseña" type="password" autocomplete="new-password" :required="true" />
            <x-campo name="password_confirmation" label="Confirmar contraseña" type="password" autocomplete="new-password" :required="true" />
            <div class="fila" style="margin-top:.4rem">
                <a href="{{ route('login') }}">Ya tengo cuenta</a>
                <button class="btn" type="submit">Registrarme</button>
            </div>
        </form>
    </div>
@endsection
