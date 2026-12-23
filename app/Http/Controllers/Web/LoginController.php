<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Middleware\VerificarUsuarioActivo;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    /**
     * Límite de intentos FALLIDOS: 5 por minuto para cada usuario+IP y 50 cada
     * 10 minutos para cada IP. Solo suman los intentos con usuario o
     * contraseña incorrectos; un inicio de sesión correcto limpia el contador
     * de ese usuario.
     */
    private const MAX_FALLIDOS_USUARIO = 5;

    private const SEGUNDOS_USUARIO = 60;

    private const MAX_FALLIDOS_IP = 50;

    private const SEGUNDOS_IP = 600;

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

        $claveUsuario = 'login:'.Str::lower($credenciales['login']).'|'.$request->ip();
        $claveIp = 'login-ip:'.$request->ip();

        $segundos = $this->segundosDeBloqueo($claveUsuario, $claveIp);
        if ($segundos > 0) {
            return back()->withErrors([
                'login' => __('Demasiados intentos. Intenta de nuevo en :seconds segundos.', ['seconds' => $segundos]),
            ])->onlyInput('login');
        }

        $usuario = Usuario::where('usuario_login', $credenciales['login'])
            ->orWhere('correo_electronico', $credenciales['login'])
            ->first();

        if (! $usuario || ! Hash::check($credenciales['contrasena'], $usuario->contrasena)) {
            RateLimiter::hit($claveUsuario, self::SEGUNDOS_USUARIO);
            RateLimiter::hit($claveIp, self::SEGUNDOS_IP);

            return back()->withErrors([
                'login' => $this->mensajeCredencialesIncorrectas($claveUsuario, $claveIp),
            ])->onlyInput('login');
        }

        if ($usuario->estado !== 'ACTIVO') {
            return back()->withErrors(['login' => 'Este usuario se encuentra inactivo.'])->onlyInput('login');
        }

        if ($usuario->rol === 'DIRECTOR' && $usuario->director?->cargoVencido()) {
            return back()->withErrors(['login' => VerificarUsuarioActivo::MENSAJE_CARGO_VENCIDO])->onlyInput('login');
        }

        RateLimiter::clear($claveUsuario);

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

    /**
     * "Usuario o contraseña incorrectos." más los intentos que le quedan, según
     * el límite (usuario+IP o IP) que esté más cerca de bloquear.
     */
    private function mensajeCredencialesIncorrectas(string $claveUsuario, string $claveIp): string
    {
        $restantes = min(
            RateLimiter::remaining($claveUsuario, self::MAX_FALLIDOS_USUARIO),
            RateLimiter::remaining($claveIp, self::MAX_FALLIDOS_IP),
        );

        if ($restantes <= 0) {
            return 'Usuario o contraseña incorrectos. No te quedan intentos: espera '
                .$this->segundosDeBloqueo($claveUsuario, $claveIp).' segundos.';
        }

        return 'Usuario o contraseña incorrectos. '
            .($restantes === 1 ? 'Te queda 1 intento.' : "Te quedan {$restantes} intentos.");
    }

    /**
     * Segundos que faltan para poder intentar de nuevo, o 0 si no hay bloqueo.
     */
    private function segundosDeBloqueo(string $claveUsuario, string $claveIp): int
    {
        $bloqueos = [];

        if (RateLimiter::tooManyAttempts($claveUsuario, self::MAX_FALLIDOS_USUARIO)) {
            $bloqueos[] = RateLimiter::availableIn($claveUsuario);
        }

        if (RateLimiter::tooManyAttempts($claveIp, self::MAX_FALLIDOS_IP)) {
            $bloqueos[] = RateLimiter::availableIn($claveIp);
        }

        // Si hay bloqueo se informa al menos 1 segundo (availableIn puede dar 0 en el límite).
        return $bloqueos === [] ? 0 : max(1, ...$bloqueos);
    }
}
