<?php

namespace App\Providers;

use App\Contracts\PasarelaPago;
use App\Services\Pagos\PasarelaSimulada;
use App\Tenancy\TenantManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Un único contexto de tenant por petición (Service Container).
        $this->app->singleton(TenantManager::class);

        // Pasarela de pagos: hoy la simulada; para un proveedor real solo se cambia esta línea.
        $this->app->bind(PasarelaPago::class, PasarelaSimulada::class);
    }

    public function boot(): void
    {
        // Límite de intentos de inicio de sesión (fuerza bruta): 5 por minuto por correo + IP.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(strtolower((string) $request->input('email')).'|'.$request->ip())
            ->response(fn () => $request->is('api/*') || $request->expectsJson()
                ? response()->json(['message' => 'Demasiados intentos. Espera un minuto.'], 429)
                : back()->withErrors(['email' => 'Demasiados intentos. Espera un minuto e inténtalo de nuevo.'])->onlyInput('email')));

        // Límite general de la API: 120 peticiones por minuto por usuario (o IP si no hay sesión).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?: $request->ip()));

        // Control de latencia: solo registramos las consultas lentas.
        DB::listen(function (QueryExecuted $consulta) {
            if ($consulta->time >= config('libroflow.consulta_lenta_ms')) {
                Log::warning("Consulta lenta ({$consulta->time} ms): {$consulta->sql}");
            }
        });
    }
}
