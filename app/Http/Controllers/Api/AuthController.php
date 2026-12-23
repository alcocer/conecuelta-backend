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

    public function login(Request $request)
    {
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

        $claveUsuario = 'api-login:'.Str::lower((string) $request->login).'|'.$request->ip();
        $claveIp = 'api-login-ip:'.$request->ip();

        $segundos = $this->segundosDeBloqueo($claveUsuario, $claveIp);
        if ($segundos > 0) {
            return response()->json([
                'message' => __('Demasiados intentos. Intenta de nuevo en :seconds segundos.', ['seconds' => $segundos]),
            ], 429, ['Retry-After' => $segundos]);
        }

        $usuario = Usuario::where('usuario_login', $request->login)
            ->orWhere('correo_electronico', $request->login)
            ->first();

        if (! $usuario || ! Hash::check($request->contrasena, $usuario->contrasena)) {
            RateLimiter::hit($claveUsuario, self::SEGUNDOS_USUARIO);
            RateLimiter::hit($claveIp, self::SEGUNDOS_IP);

            return response()->json([
                'message' => 'Credenciales incorrectas',
            ], 401);
        }

        if ($usuario->estado !== 'ACTIVO') {
            return response()->json([
                'message' => 'El usuario se encuentra inactivo',
            ], 403);
        }

        if ($usuario->rol === 'DIRECTOR' && $usuario->director?->cargoVencido()) {
            return response()->json([
                'message' => VerificarUsuarioActivo::MENSAJE_CARGO_VENCIDO,
            ], 403);
        }

        RateLimiter::clear($claveUsuario);

        $token = $usuario->createToken('token-'.$usuario->usuario_login)->plainTextToken;

        return response()->json([
            'usuario' => $usuario,
            'perfil' => $usuario->perfilRol(),
            'token' => $token,
        ]);
    }

    public function me(Request $request)
    {
        $usuario = $request->user();

        return response()->json([
            'usuario' => $usuario,
            'perfil' => $usuario->perfilRol(),
        ]);
    }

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
