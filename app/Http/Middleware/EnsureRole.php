<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware 'role': restringe una ruta a ciertos roles. Responde 403 (en JSON
 * si la ruta es /api/*).
 */
class EnsureRole
{
    /**
     * Permite el paso solo si el usuario autenticado tiene uno de los roles indicados.
     * Uso en rutas: ->middleware('role:ADMINISTRADOR,DIRECTOR')
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        if (! $usuario || ! in_array($usuario->rol, $roles, true)) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => 'No tiene permisos para realizar esta acción.',
                ], 403);
            }

            abort(403, 'No tiene permisos para realizar esta acción.');
        }

        return $next($request);
    }
}
