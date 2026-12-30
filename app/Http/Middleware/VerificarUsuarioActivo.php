<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * En cada petición autenticada confirma que el usuario siga ACTIVO y, si es
 * DIRECTOR, que su cargo no haya vencido (fecha_fin_cargo). Si no, borra
 * todos sus tokens de Sanctum, cierra su sesión web y lo saca del sistema.
 * Si quien llega es un MAESTRO o un ALUMNO (que nunca inician sesión: una
 * sesión o un token viejo), también se borran sus tokens y su sesión y se
 * responde 403.
 * Uso en rutas, después del middleware de autenticación:
 * ->middleware(['auth', 'activo']) o ->middleware(['auth:sanctum', 'activo'])
 */
class VerificarUsuarioActivo
{
    public const MENSAJE_INACTIVO = 'Este usuario se encuentra inactivo.';

    public const MENSAJE_CARGO_VENCIDO = 'El cargo de este director ya terminó; no puede acceder al sistema.';

    public const MENSAJE_SIN_ACCESO = 'Los maestros y los alumnos no tienen acceso al sistema.';

    /**
     * Deja pasar la petición si el usuario sigue activo. Si no, borra todos sus
     * tokens de Sanctum y cierra su sesión web; responde 401 en la API o
     * regresa al login con el motivo en el panel web.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario instanceof Usuario) {
            return $next($request);
        }

        // Maestros y alumnos no inician sesión: se cierra lo que tengan y 403.
        if (! $usuario->puedeIniciarSesion()) {
            $this->cerrarAcceso($request, $usuario);

            if ($request->is('api/*')) {
                return response()->json(['message' => self::MENSAJE_SIN_ACCESO], 403);
            }

            abort(403, self::MENSAJE_SIN_ACCESO);
        }

        $motivo = self::motivoDeBloqueo($usuario);

        if ($motivo === null) {
            return $next($request);
        }

        $this->cerrarAcceso($request, $usuario);

        if ($request->is('api/*')) {
            return response()->json(['message' => $motivo], 401);
        }

        return redirect()->route('login')->withErrors(['login' => $motivo]);
    }

    /**
     * Borra todos los tokens de Sanctum del usuario y, si hay sesión web, la
     * cierra e invalida.
     */
    private function cerrarAcceso(Request $request, Usuario $usuario): void
    {
        $usuario->tokens()->delete();

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    /**
     * Mensaje que explica por qué el usuario ya no puede entrar, o null si puede.
     */
    public static function motivoDeBloqueo(Usuario $usuario): ?string
    {
        if ($usuario->estado !== 'ACTIVO') {
            return self::MENSAJE_INACTIVO;
        }

        if ($usuario->rol === 'DIRECTOR' && $usuario->director?->cargoVencido()) {
            return self::MENSAJE_CARGO_VENCIDO;
        }

        return null;
    }
}
