<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use App\Services\Auditor;
use App\Tenancy\TenantManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request, TenantManager $tenants, Auditor $auditor): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $usuario = User::where('tenant_id', $tenants->id())->where('email', $datos['email'])->first();
        if (! $usuario || ! Hash::check($datos['password'], $usuario->password)) {
            $auditor->registrar('login.fallido', $usuario, ['email' => $datos['email'], 'canal' => 'api']);

            return response()->json(['message' => 'Credenciales incorrectas.'], 401);
        }

        $plano = Str::random(48);
        $usuario->tokens()->create([
            'nombre' => 'api',
            'token' => hash('sha256', $plano),
            'expires_at' => now()->addDays(7),
        ]);

        $auditor->registrar('login.ok', $usuario, ['canal' => 'api'], $usuario->id);

        return response()->json([
            'token' => $plano,
            'tipo' => 'Bearer',
            'expira_en_dias' => 7,
            'usuario' => $this->usuario($usuario, $tenants),
        ]);
    }

    public function yo(Request $request, TenantManager $tenants): JsonResponse
    {
        return response()->json($this->usuario($request->user(), $tenants));
    }

    public function logout(Request $request, Auditor $auditor): JsonResponse
    {
        $auditor->registrar('logout', $request->user(), ['canal' => 'api']);
        ApiToken::where('token', hash('sha256', (string) $request->bearerToken()))->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    private function usuario(User $usuario, TenantManager $tenants): array
    {
        return [
            'id' => $usuario->id,
            'nombre' => $usuario->name,
            'email' => $usuario->email,
            'rol' => $usuario->rol,
            'libreria' => $tenants->tenant()?->slug,
        ];
    }
}
