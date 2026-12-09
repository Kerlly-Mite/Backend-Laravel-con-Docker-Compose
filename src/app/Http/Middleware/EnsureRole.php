<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** MIDDLEWARE DE AUTORIZACIÓN (RBAC): uso `->middleware('rol:admin')`. Responde 403 si el rol no alcanza. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        if (! $usuario || ! in_array($usuario->rol, $roles, true)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'No tienes permiso para esta acción.'], 403);
            }

            return redirect()->route('panel')->with('error', 'Esa sección es solo para el administrador de la librería.');
        }

        return $next($request);
    }
}
