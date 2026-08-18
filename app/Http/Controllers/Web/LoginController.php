<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    public function mostrar()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credenciales = $request->validate([
            'login' => 'required|string',
            'contrasena' => 'required|string',
        ]);

        $usuario = Usuario::where('usuario_login', $credenciales['login'])
            ->orWhere('correo_electronico', $credenciales['login'])
            ->first();

        if (! $usuario || ! Hash::check($credenciales['contrasena'], $usuario->contrasena)) {
            return back()->withErrors(['login' => 'Usuario o contraseña incorrectos.'])->onlyInput('login');
        }

        if ($usuario->estado !== 'ACTIVO') {
            return back()->withErrors(['login' => 'Este usuario se encuentra inactivo.'])->onlyInput('login');
        }

        Auth::login($usuario, $request->boolean('recordar'));
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
