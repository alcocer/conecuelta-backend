<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware 'oculto': oculta temporalmente una sección completa según
 * config/visibilidad.php.
 */
class OcultarSeccion
{
    /**
     * Bloquea por completo una sección (para todos los roles, incluido
     * ADMINISTRADOR) mientras su clave esté en config('visibilidad.ocultas').
     * Responde 404, como si la ruta no existiera, en vez de 403, para no
     * insinuar que la sección existe pero está prohibida.
     * Uso en rutas: ->middleware('oculto:inscripciones')
     */
    public function handle(Request $request, Closure $next, string $seccion): Response
    {
        if (in_array($seccion, config('visibilidad.ocultas', []), true)) {
            abort(404);
        }

        return $next($request);
    }
}
