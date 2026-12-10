@php
    $tenant = app(\App\Tenancy\TenantManager::class)->tenant();
    $usuario = auth()->user();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0e94a8">
    <title>@yield('titulo', 'LibroFlow') · {{ $tenant?->name }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <header class="topbar">
        <button id="menuBtn" class="burger" type="button" aria-label="Abrir o cerrar el menú" aria-expanded="false" aria-controls="drawer">
            <span></span><span></span><span></span>
        </button>
        <a class="marca" href="{{ route('panel') }}"><img src="{{ asset('img/logo.svg') }}" alt="" width="34" height="34"> LibroFlow</a>
        <span class="pastilla">{{ $tenant?->name }}</span>
    </header>

    <div id="overlay" class="overlay"></div>
    <nav id="drawer" class="drawer" aria-hidden="true" aria-label="Menú principal">
        <div class="drawer-head">
            <img src="{{ asset('img/logo.svg') }}" alt="" width="42" height="42">
            <div>
                <strong>{{ $tenant?->name }}</strong>
                <small>{{ $usuario->name }} · {{ $usuario->esAdmin() ? 'Administrador' : 'Cliente' }}</small>
            </div>
        </div>
        <a href="{{ route('panel') }}" @class(['activo' => request()->routeIs('panel')])>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
            Panel
        </a>
        <a href="{{ route('libros.index') }}" @class(['activo' => request()->routeIs('libros.*')])>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 19a2 2 0 0 1 2-2h13"/></svg>
            Catálogo
        </a>
        <a href="{{ route('pedidos.index') }}" @class(['activo' => request()->routeIs('pedidos.*')])>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 12H7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
            {{ $usuario->esAdmin() ? 'Pedidos' : 'Mis pedidos' }}
        </a>
        @if ($usuario->esAdmin())
            <a href="{{ route('auditoria.index') }}" @class(['activo' => request()->routeIs('auditoria.*')])>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>
                Auditoría
            </a>
        @endif
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="drawer-salir" type="submit">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="20" height="20"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/></svg>
                Cerrar sesión
            </button>
        </form>
    </nav>

    <main class="pagina">
        <x-flash />
        <div class="encabezado"><h1>@yield('cabecera')</h1>@yield('acciones')</div>
        @yield('content')
    </main>
    <script src="{{ asset('js/app.js') }}" defer></script>
</body>
</html>
