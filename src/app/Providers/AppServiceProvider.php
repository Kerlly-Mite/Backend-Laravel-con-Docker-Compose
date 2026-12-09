<?php

namespace App\Providers;

use App\Tenancy\TenantManager;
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
    }

    public function boot(): void
    {
        // Control de latencia: solo registramos las consultas lentas.
        DB::listen(function (QueryExecuted $consulta) {
            if ($consulta->time >= config('libroflow.consulta_lenta_ms')) {
                Log::warning("Consulta lenta ({$consulta->time} ms): {$consulta->sql}");
            }
        });
    }
}
