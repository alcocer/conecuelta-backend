<?php

namespace App\Http\Middleware;

use App\Services\PermisoAreaService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware 'area:<clave>': un administrador que no es el general solo pasa
 * si tiene marcada esa área (PermisoAreaService::AREAS); si no, 403 (en JSON
 * si la ruta es /api/*). A los demás roles no los restringe.
 */
class PermisoArea
{
    public function __construct(private PermisoAreaService $permisos) {}

    public function handle(Request $request, Closure $next, string $area): Response
    {
        $usuario = $request->user();

        if ($usuario && ! $this->permisos->tieneArea($usuario, $area)) {
            $mensaje = PermisoAreaService::mensajeSinArea($area);

            if ($request->is('api/*')) {
                return response()->json(['message' => $mensaje], 403);
            }

            abort(403, $mensaje);
        }

        return $next($request);
    }
}
