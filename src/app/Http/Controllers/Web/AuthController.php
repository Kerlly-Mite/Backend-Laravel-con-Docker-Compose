<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegistroRequest;
use App\Models\User;
use App\Services\Auditor;
use App\Tenancy\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function mostrarLogin()
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request, TenantManager $tenants, Auditor $auditor)
    {
        $credenciales = [
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'tenant_id' => $tenants->id(), // el usuario debe pertenecer a ESTA librería
        ];

        if (! Auth::attempt($credenciales, $request->boolean('recordar'))) {
            $auditor->registrar('login.fallido', null, ['email' => $credenciales['email'], 'canal' => 'web']);

            return back()->withErrors(['email' => 'Correo o contraseña incorrectos.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $auditor->registrar('login.ok', Auth::user(), ['canal' => 'web'], Auth::id());

        return redirect()->intended(route('panel'));
    }

    public function mostrarRegistro()
    {
        return view('auth.registro');
    }

    public function registro(RegistroRequest $request, TenantManager $tenants, Auditor $auditor)
    {
        $usuario = User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'tenant_id' => $tenants->id(),
            'rol' => 'cliente',
        ]);

        Auth::login($usuario);
        $auditor->registrar('usuario.registrado', $usuario, ['email' => $usuario->email], $usuario->id);
        $request->session()->regenerate();

        return redirect()->route('panel')->with('ok', 'Cuenta creada. ¡Bienvenido a '.$tenants->tenant()->name.'!');
    }

    public function logout(Request $request, Auditor $auditor)
    {
        $auditor->registrar('logout', $request->user(), ['canal' => 'web']);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('ok', 'Sesión cerrada.');
    }
}
