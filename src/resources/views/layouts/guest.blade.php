<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#3b6df0">
    <title>@yield('titulo', 'Acceso') · LibroFlow</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <main class="invitado">
        <a class="marca" href="{{ url('/') }}"><img src="{{ asset('img/logo.svg') }}" alt="" width="48" height="48"> LibroFlow</a>
        @yield('content')
    </main>
</body>
</html>
