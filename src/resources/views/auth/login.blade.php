@extends('layouts.guest')
@section('titulo', 'Iniciar sesión')
@section('content')
    @php $tenant = app(\App\Tenancy\TenantManager::class)->tenant(); @endphp
    <div class="caja">
        <x-flash />
        <h1 style="font-size:1.35rem">Iniciar sesión</h1>
        <p class="muted" style="margin:.3rem 0 1.1rem">{{ $tenant->name }}</p>
        <form method="POST" action="{{ route('login') }}">
            @csrf
            <x-campo name="email" label="Correo electrónico" type="email" autocomplete="email" :required="true" :autofocus="true" />
            <x-campo name="password" label="Contraseña" type="password" autocomplete="current-password" :required="true" />
            <div class="fila" style="margin-top:.4rem">
                <a href="{{ route('registro') }}">Crear cuenta de cliente</a>
                <button class="btn" type="submit">Entrar</button>
            </div>
        </form>
        <p class="demo">Cuentas de prueba (clave <strong>password</strong>):<br>
            {{ 'admin@'.$tenant->slug.'.test' }} · {{ 'cliente@'.$tenant->slug.'.test' }}</p>
    </div>
@endsection
