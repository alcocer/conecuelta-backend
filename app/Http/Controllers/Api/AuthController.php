<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\VerificarUsuarioActivo;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Autenticación de la API con tokens de Sanctum: login, datos del usuario
 * actual y cierre de sesión. El login limita los intentos fallidos por
 * usuario+IP y por IP.
 */
class AuthController extends Controller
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
     * Valida login (usuario o correo) y contraseña. Si hay demasiados intentos
     * fallidos responde 429 con Retry-After; si las credenciales son incorrectas
     * suma un intento y responde 401; si el usuario está inactivo o es un director
     * con cargo vencido responde 403. Si todo es correcto reinicia el contador del
     * usuario y devuelve un token nuevo junto con el usuario y su perfil de rol.
     */
    public function login(Request $request)
    {
        // Revisa que vengan el login y la contraseña.
        $validator = Validator::make($request->all(), [
            'login' => 'required|string',
            'contrasena' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Datos inválidos',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Contadores de intentos fallidos: uno por usuario+IP y otro solo por IP
        // (para frenar a quien prueba muchos usuarios desde la misma IP).
        $claveUsuario = 'api-login:'.Str::lower((string) $request->login).'|'.$request->ip();
        $claveIp = 'api-login-ip:'.$request->ip();

        // Si alguno de los dos contadores llegó al límite, se rechaza sin revisar la contraseña.
        $segundos = $this->segundosDeBloqueo($claveUsuario, $claveIp);
        if ($segundos > 0) {
            return response()->json([
                'message' => __('Demasiados intentos. Intenta de nuevo en :seconds segundos.', ['seconds' => $segundos]),
            ], 429, ['Retry-After' => $segundos]);
        }

        // Se puede iniciar sesión con el nombre de usuario o con el correo.
        $usuario = Usuario::where('usuario_login', $request->login)
            ->orWhere('correo_electronico', $request->login)
            ->first();

        // Credenciales incorrectas: suma un intento fallido en ambos contadores.
        // Maestros y alumnos no inician sesión: reciben la misma respuesta que
        // unas credenciales incorrectas (aunque un dato viejo conserve contraseña).
        if (! $usuario || ! $usuario->puedeIniciarSesion() || ! Hash::check($request->contrasena, (string) $usuario->contrasena)) {
            RateLimiter::hit($claveUsuario, self::SEGUNDOS_USUARIO);
            RateLimiter::hit($claveIp, self::SEGUNDOS_IP);

            return response()->json([
                'message' => 'Credenciales incorrectas',
            ], 401);
        }

        // Un usuario inactivo no puede iniciar sesión.
        if ($usuario->estado !== 'ACTIVO') {
            return response()->json([
                'message' => 'El usuario se encuentra inactivo',
            ], 403);
        }

        // Un director cuyo cargo ya terminó tampoco puede iniciar sesión.
        if ($usuario->rol === 'DIRECTOR' && $usuario->director?->cargoVencido()) {
            return response()->json([
                'message' => VerificarUsuarioActivo::MENSAJE_CARGO_VENCIDO,
            ], 403);
        }

        // Inicio de sesión correcto: se reinicia el contador de ese usuario.
        RateLimiter::clear($claveUsuario);

        // Se emite un token de Sanctum que el cliente enviará como "Bearer" en cada petición.
        $token = $usuario->createToken('token-'.$usuario->usuario_login)->plainTextToken;

        return response()->json([
            'usuario' => $usuario,
            'perfil' => $usuario->perfilRol(),
            'token' => $token,
        ]);
    }

    /**
     * Devuelve el usuario autenticado y su perfil según el rol (administrador, director, etc.).
     */
    public function me(Request $request)
    {
        $usuario = $request->user();

        return response()->json([
            'usuario' => $usuario,
            'perfil' => $usuario->perfilRol(),
        ]);
    }

    /**
     * Revoca solo el token con el que se hizo la petición (cierra esa sesión de la API).
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Sesión cerrada correctamente',
        ]);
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
