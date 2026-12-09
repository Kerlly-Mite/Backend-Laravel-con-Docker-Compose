<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Exige que ResolveTenant haya encontrado una librería; si no, 400 (API) o la portada (web). */
class EnsureTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app(TenantManager::class)->tenant() === null) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Indica la librería con el subdominio o la cabecera X-Tenant.'], 400);
            }

            return redirect()->route('landing');
        }

        return $next($request);
    }
}
