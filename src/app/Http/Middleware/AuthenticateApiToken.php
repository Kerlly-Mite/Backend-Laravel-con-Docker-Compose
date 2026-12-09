<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * MIDDLEWARE DE AUTENTICACIÓN (API sin estado, token Bearer).
 *
 *  1. Extrae el token del header Authorization.
 *  2. Valida su firma (hash SHA-256) y su vigencia en `api_tokens`.
 *  3. Verifica que el usuario pertenezca al tenant de la petición (si no: 403).
 *  4. Inyecta el usuario en la petición para el resto de la lógica aislada.
 */
class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plano = $request->bearerToken();
        if (! $plano) {
            return $this->denegar('Falta el token Bearer en la cabecera Authorization.', 401);
        }

        $token = ApiToken::with('user')
            ->where('token', hash('sha256', $plano))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        if (! $token || ! $token->user) {
            return $this->denegar('Token inválido o expirado.', 401);
        }

        if ((int) $token->user->tenant_id !== (int) app(TenantManager::class)->id()) {
            return $this->denegar('El token pertenece a otra librería.', 403);
        }

        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subMinutes(5))) {
            $token->forceFill(['last_used_at' => now()])->save();
        }

        Auth::setUser($token->user);
        $request->setUserResolver(fn () => $token->user);

        return $next($request);
    }

    private function denegar(string $mensaje, int $estado): Response
    {
        return response()->json(['message' => $mensaje], $estado);
    }
}
