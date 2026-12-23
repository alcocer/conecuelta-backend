<?php

/*
 * Arranque de la aplicación: archivos de rutas, middleware (alias, proxies de
 * confianza, redirección de invitados) y manejo de errores de la API.
 */

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Nombres cortos de los middleware propios para usarlos en las rutas:
        // role:ROL1,ROL2 (EnsureRole), oculto:<seccion> (OcultarSeccion),
        // activo (VerificarUsuarioActivo), area:<clave> (PermisoArea: áreas de
        // cada administrador) y admin.general (SoloAdministradorGeneral).
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
            'oculto' => \App\Http\Middleware\OcultarSeccion::class,
            'activo' => \App\Http\Middleware\VerificarUsuarioActivo::class,
            'area' => \App\Http\Middleware\PermisoArea::class,
            'admin.general' => \App\Http\Middleware\SoloAdministradorGeneral::class,
        ]);

        // Producción está detrás del proxy de Cloudflare: solo se confía en
        // sus rangos de IP (https://www.cloudflare.com/ips/) para que
        // $request->ip() sea la IP real del visitante. Solo se leen
        // X-Forwarded-For y X-Forwarded-Proto: Cloudflare reenvía sin
        // filtrar los demás X-Forwarded-* que mande el cliente.
        $middleware->trustProxies(
            at: [
                '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
                '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
                '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
                '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
                '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
                '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
            ],
            headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO,
        );

        // Las rutas /api son JSON puro (nunca redirigir, ver withExceptions
        // más abajo); las rutas web sí tienen una página de login real.
        $middleware->redirectGuestsTo(fn ($request) => $request->is('api/*') ? null : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Esta app es una API pura: toda ruta bajo /api debe responder JSON
        // sin importar el header Accept que mande el cliente. Sin esto,
        // Laravel intenta redirigir las excepciones de autenticación a una
        // ruta de login web que no existe aquí, y eso termina en un 500.
        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($e instanceof \Illuminate\Validation\ValidationException) {
                return response()->json([
                    'message' => 'Datos inválidos',
                    'errors' => $e->errors(),
                ], 422);
            }

            if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            if ($e instanceof \Illuminate\Auth\Access\AuthorizationException) {
                return response()->json(['message' => 'No tiene permisos para realizar esta acción.'], 403);
            }

            if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                || $e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                return response()->json(['message' => 'Recurso no encontrado.'], 404);
            }

            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return response()->json(['message' => $e->getMessage() ?: 'Error'], $e->getStatusCode());
            }

            return response()->json([
                'message' => config('app.debug') ? $e->getMessage() : 'Error interno del servidor.',
            ], 500);
        });
    })->create();
