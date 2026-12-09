<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MIDDLEWARE DE TENANT. Resuelve la librería (tenant) y la fija en el TenantManager.
 *
 *  - Web: por subdominio ({slug}.localhost).
 *  - API: por subdominio o cabecera `X-Tenant`.
 *  - Sin tenant (localhost): dominio central; las rutas protegidas lo exigen con `EnsureTenant`.
 *
 * Desde aquí el scope global de Eloquent (BelongsToTenant) filtra TODAS las consultas por tenant_id.
 */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $esApi = $request->is('api/*') || $request->expectsJson();
        $slug = $this->slugDelHost($request->getHost()) ?? $request->header('X-Tenant');

        if ($slug === null || $slug === '') {
            return $next($request);
        }

        $tenant = Tenant::where('slug', $slug)->first();
        if (! $tenant) {
            return $esApi
                ? response()->json(['message' => 'La librería indicada no existe.'], 404)
                : abort(404, 'La librería indicada no existe.');
        }

        app(TenantManager::class)->setTenant($tenant);

        // Usuario web autenticado en otra librería → lo llevamos a la suya.
        $usuario = $request->is('api/*') ? null : $request->user();
        if ($usuario && $usuario->tenant_id !== $tenant->id && $usuario->tenant) {
            return redirect()->to($usuario->tenant->url($request, $request->getRequestUri()));
        }

        return $next($request);
    }

    private function slugDelHost(string $host): ?string
    {
        $sufijo = '.'.config('tenancy.dominio_base', 'localhost');
        if (! str_ends_with($host, $sufijo)) {
            return null;
        }
        $resto = substr($host, 0, -strlen($sufijo));

        return explode('.', $resto)[0] ?: null;
    }
}
