<?php

namespace App\Http\Middleware;

use App\Services\PermisoAreaService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware 'admin.general': solo deja pasar al administrador general
 * (administrador.es_general). Lo usa la sección Administradores; a cualquier
 * otro usuario le responde 403 (en JSON si la ruta es /api/*).
 */
class SoloAdministradorGeneral
{
    public function __construct(private PermisoAreaService $permisos) {}

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario || ! $this->permisos->esGeneral($usuario)) {
            if ($request->is('api/*')) {
                return response()->json(['message' => PermisoAreaService::MENSAJE_SOLO_GENERAL], 403);
            }

            abort(403, PermisoAreaService::MENSAJE_SOLO_GENERAL);
        }

        return $next($request);
    }
}
