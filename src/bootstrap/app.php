<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureTenant;
use App\Http\Middleware\MeasureLatency;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Global: medir latencia de toda respuesta.
        $middleware->append(MeasureLatency::class);

        // Tenant: se resuelve en los grupos web y api antes de cualquier ruta.
        $middleware->appendToGroup('web', ResolveTenant::class);
        $middleware->appendToGroup('api', ResolveTenant::class);

        // Alias para usar en las rutas: ->middleware('tenant' | 'auth.token' | 'rol:admin')
        $middleware->alias([
            'tenant' => EnsureTenant::class,
            'auth.token' => AuthenticateApiToken::class,
            'rol' => EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
