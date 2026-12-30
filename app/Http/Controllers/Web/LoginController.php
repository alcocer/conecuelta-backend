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

/**
 * Inicio y cierre de sesión del panel web, con límite de intentos fallidos
 * por usuario+IP y por IP.
 */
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

    /**
     * Muestra el formulario de login, o manda al tablero si ya hay sesión iniciada.
     */
    public function mostrar()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    /**
     * Valida las credenciales (login o correo). Si hay bloqueo por intentos
     * muestra los segundos que faltan; si son incorrectas suma un intento y dice
     * cuántos quedan; rechaza usuarios inactivos y directores con cargo vencido.
     * Si todo es correcto reinicia el contador del usuario, inicia sesión y
     * regenera la sesión.
     */
    public function login(Request $request)
    {
        // Revisa que vengan el login y la contraseña.
        $credenciales = $request->validate([
            'login' => 'required|string',
            'contrasena' => 'required|string',
        ]);

        // Contadores de intentos fallidos: uno por usuario+IP y otro solo por IP
        // (para frenar a quien prueba muchos usuarios desde la misma IP).
        $claveUsuario = 'login:'.Str::lower($credenciales['login']).'|'.$request->ip();
        $claveIp = 'login-ip:'.$request->ip();

        // Si alguno de los dos contadores llegó al límite, se rechaza sin revisar la contraseña.
        $segundos = $this->segundosDeBloqueo($claveUsuario, $claveIp);
        if ($segundos > 0) {
            return back()->withErrors([
                'login' => __('Demasiados intentos. Intenta de nuevo en :seconds segundos.', ['seconds' => $segundos]),
            ])->onlyInput('login');
        }

        // Se puede iniciar sesión con el nombre de usuario o con el correo.
        $usuario = Usuario::where('usuario_login', $credenciales['login'])
            ->orWhere('correo_electronico', $credenciales['login'])
            ->first();

        // Credenciales incorrectas: suma un intento fallido y avisa cuántos quedan.
        // Maestros y alumnos no inician sesión: se les responde igual que a unas
        // credenciales incorrectas (aunque un dato viejo conserve contraseña).
        if (! $usuario || ! $usuario->puedeIniciarSesion() || ! Hash::check($credenciales['contrasena'], (string) $usuario->contrasena)) {
            RateLimiter::hit($claveUsuario, self::SEGUNDOS_USUARIO);
            RateLimiter::hit($claveIp, self::SEGUNDOS_IP);

            return back()->withErrors([
                'login' => $this->mensajeCredencialesIncorrectas($claveUsuario, $claveIp),
            ])->onlyInput('login');
        }

        // Un usuario inactivo no puede iniciar sesión.
        if ($usuario->estado !== 'ACTIVO') {
            return back()->withErrors(['login' => 'Este usuario se encuentra inactivo.'])->onlyInput('login');
        }

        // Un director cuyo cargo ya terminó tampoco puede iniciar sesión.
        if ($usuario->rol === 'DIRECTOR' && $usuario->director?->cargoVencido()) {
            return back()->withErrors(['login' => VerificarUsuarioActivo::MENSAJE_CARGO_VENCIDO])->onlyInput('login');
        }

        // Inicio de sesión correcto: se reinicia el contador de ese usuario.
        RateLimiter::clear($claveUsuario);

        // Inicia la sesión y genera un id de sesión nuevo (evita la fijación de sesión).
        // Sin "recordar sesión" (la tabla usuario no tiene remember_token): la
        // sesión vence tras SESSION_LIFETIME minutos sin actividad.
        Auth::login($usuario);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Cierra la sesión, la invalida, regenera el token CSRF y regresa al login.
     */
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
