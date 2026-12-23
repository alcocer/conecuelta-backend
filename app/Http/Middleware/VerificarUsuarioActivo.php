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
 * Uso en rutas, después del middleware de autenticación:
 * ->middleware(['auth', 'activo']) o ->middleware(['auth:sanctum', 'activo'])
 */
class VerificarUsuarioActivo
{
    public const MENSAJE_INACTIVO = 'Este usuario se encuentra inactivo.';

    public const MENSAJE_CARGO_VENCIDO = 'El cargo de este director ya terminó; no puede acceder al sistema.';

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

        $motivo = self::motivoDeBloqueo($usuario);

        if ($motivo === null) {
            return $next($request);
        }

        $usuario->tokens()->delete();

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->is('api/*')) {
            return response()->json(['message' => $motivo], 401);
        }

        return redirect()->route('login')->withErrors(['login' => $motivo]);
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
