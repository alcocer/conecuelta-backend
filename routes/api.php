<?php

/*
 * Rutas de la API JSON (prefijo /api, autenticación con tokens de Sanctum).
 *
 * - Públicas: el login y la verificación de constancias por código.
 * - Las demás exigen un token válido ('auth:sanctum') y un usuario que siga
 *   activo ('activo'), y se limitan por rol con 'role:...'.
 * - Los apiResource llevan ->names('api.*') para no chocar con los nombres de
 *   las rutas web.
 * - Permisos por área (Fase 4), igual que en routes/web.php: 'area:<clave>'
 *   limita al ADMINISTRADOR que no es el general a sus áreas marcadas; en
 *   maestros, cursos, tutores, alumnos, inscripciones, pagos, asistencia y
 *   constancias el ADMINISTRADOR solo consulta. Administradores: solo el
 *   administrador general ('admin.general').
 * - Personas (administradores, directores, maestros, alumnos y tutores):
 *   DELETE ya no borra, da de baja (pide motivo_baja) y responde 200 con el
 *   registro; POST .../reactivar las vuelve a ACTIVO. DELETE ...?definitivo=1
 *   elimina definitivamente y solo lo puede hacer el administrador general
 *   (403 para cualquier otro). En maestros, alumnos y tutores esa ruta admite
 *   ADMINISTRADOR y DIRECTOR, y el controlador decide: la baja es del
 *   DIRECTOR de la casa y la eliminación, del general. GET .../historial:
 *   ver HistorialPersonaService.
 * - El municipio se manda como cve_mun (clave del catálogo, GET /api/municipios)
 *   y las respuestas traen cve_mun y nombre_municipio.
 */

use App\Http\Controllers\Api\AdministradorController;
use App\Http\Controllers\Api\AlumnoController;
use App\Http\Controllers\Api\AsistenciaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CasaCulturaController;
use App\Http\Controllers\Api\ConstanciaController;
use App\Http\Controllers\Api\CursoController;
use App\Http\Controllers\Api\DirectorController;
use App\Http\Controllers\Api\EstadisticaController;
use App\Http\Controllers\Api\InscripcionController;
use App\Http\Controllers\Api\MaestroController;
use App\Http\Controllers\Api\MunicipioController;
use App\Http\Controllers\Api\PagoController;
use App\Http\Controllers\Api\PersonaEstadoController;
use App\Http\Controllers\Api\TutorController;
use Illuminate\Support\Facades\Route;

// Rutas públicas. El login limita los intentos fallidos dentro de
// AuthController; la verificación de constancias admite 30 consultas por
// minuto por IP.
Route::post('/login', [AuthController::class, 'login']);
Route::middleware(['oculto:constancias', 'throttle:30,1'])
    ->get('/constancias/verificar/{codigo}', [ConstanciaController::class, 'verificar']);

// Rutas protegidas (requieren token de Sanctum y que el usuario siga ACTIVO;
// un DIRECTOR con el cargo vencido tampoco entra). Si no, se borran sus tokens.
Route::middleware(['auth:sanctum', 'activo'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Catálogo de municipios de Chiapas: solo lectura, para cualquier
    // usuario con sesión (las altas y cambios mandan cve_mun).
    Route::get('/municipios', [MunicipioController::class, 'index'])->name('api.municipios.index');

    // ---------------------------------------------------------------
    // Casas de cultura: ADMIN (con el área) ve todas y los demás solo la
    // suya; solo ADMIN crea/elimina; ADMIN o el DIRECTOR de esa casa puede
    // editarla.
    // ---------------------------------------------------------------
    Route::middleware('area:casas')->group(function () {
        Route::get('/casas-cultura', [CasaCulturaController::class, 'index']);
        Route::get('/casas-cultura/{casaCultura}', [CasaCulturaController::class, 'show']);
        Route::middleware('role:ADMINISTRADOR')->group(function () {
            Route::post('/casas-cultura', [CasaCulturaController::class, 'store']);
            Route::delete('/casas-cultura/{casaCultura}', [CasaCulturaController::class, 'destroy']);
        });
        Route::middleware('role:ADMINISTRADOR,DIRECTOR')->match(['put', 'patch'], '/casas-cultura/{casaCultura}', [CasaCulturaController::class, 'update']);
    });

    // ---------------------------------------------------------------
    // Cursos: ADMINISTRADOR (con el área)/DIRECTOR/MAESTRO/ALUMNO pueden
    // listar/ver (ya viene filtrado por rol en el controlador); solo
    // DIRECTOR administra.
    // ---------------------------------------------------------------
    Route::middleware('area:cursos')->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO,ALUMNO')->group(function () {
            Route::get('/cursos', [CursoController::class, 'index']);
            Route::get('/cursos/{curso}', [CursoController::class, 'show']);
            // Carta compromiso del curso (archivo privado; solo quien ve el curso).
            Route::get('/cursos/{curso}/carta-compromiso', [CursoController::class, 'cartaCompromiso']);
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::post('/cursos', [CursoController::class, 'store']);
            Route::match(['put', 'patch'], '/cursos/{curso}', [CursoController::class, 'update']);
            Route::delete('/cursos/{curso}', [CursoController::class, 'destroy']);
        });
    });

    // ---------------------------------------------------------------
    // Inscripciones: listar/ver filtrado por rol; solo DIRECTOR inscribe,
    // modifica o elimina. Al inscribir puede enviar también el "pago" (si la
    // sección Pagos está visible). Si el alumno se había retirado del curso,
    // POST /inscripciones responde 409 con el id_inscripcion retirado, y el
    // DIRECTOR la reactiva con POST /inscripciones/{id}/reactivar.
    // ---------------------------------------------------------------
    Route::middleware(['oculto:inscripciones', 'area:inscripciones'])->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO,ALUMNO')->group(function () {
            Route::get('/inscripciones', [InscripcionController::class, 'index']);
            Route::get('/inscripciones/{inscripcion}', [InscripcionController::class, 'show']);
        });
        Route::middleware('role:ADMINISTRADOR,DIRECTOR')
            ->get('/inscripciones/{inscripcion}/comprobante', [InscripcionController::class, 'comprobante']);
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::post('/inscripciones', [InscripcionController::class, 'store']);
            Route::post('/inscripciones/{inscripcion}/reactivar', [InscripcionController::class, 'reactivar']);
            Route::match(['put', 'patch'], '/inscripciones/{inscripcion}', [InscripcionController::class, 'update']);
            Route::delete('/inscripciones/{inscripcion}', [InscripcionController::class, 'destroy']);
        });
    });

    // ---------------------------------------------------------------
    // Pagos: ver filtrado por rol (el ALUMNO ve los suyos); solo DIRECTOR
    // registra, edita o elimina pagos.
    // ---------------------------------------------------------------
    Route::middleware(['oculto:pagos', 'area:pagos'])->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO,ALUMNO')->group(function () {
            Route::get('/pagos', [PagoController::class, 'index']);
            Route::get('/pagos/{pago}', [PagoController::class, 'show']);
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::post('/pagos', [PagoController::class, 'store']);
            Route::match(['put', 'patch'], '/pagos/{pago}', [PagoController::class, 'update']);
            Route::delete('/pagos/{pago}', [PagoController::class, 'destroy']);
        });
    });

    // ---------------------------------------------------------------
    // Asistencias: el ADMINISTRADOR (con el área) solo consulta;
    // DIRECTOR/MAESTRO pasan lista (el MAESTRO solo en sus propios cursos,
    // validado en el controlador).
    // ---------------------------------------------------------------
    Route::middleware(['oculto:asistencia', 'area:asistencia'])->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO')
            ->get('/asistencias', [AsistenciaController::class, 'index']);
        Route::middleware('role:DIRECTOR,MAESTRO')->group(function () {
            Route::post('/asistencias', [AsistenciaController::class, 'store']);
            Route::post('/asistencias/masiva', [AsistenciaController::class, 'storeMasiva']);
            Route::match(['put', 'patch'], '/asistencias/{asistencia}', [AsistenciaController::class, 'update']);
            Route::delete('/asistencias/{asistencia}', [AsistenciaController::class, 'destroy']);
        });
    });

    // ---------------------------------------------------------------
    // Constancias: ADMINISTRADOR (con el área)/DIRECTOR/MAESTRO/ALUMNO ven
    // filtrado por rol; solo DIRECTOR emite o elimina (documento oficial).
    // ---------------------------------------------------------------
    Route::middleware(['oculto:constancias', 'area:constancias'])->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO,ALUMNO')->group(function () {
            Route::get('/constancias', [ConstanciaController::class, 'index']);
            Route::get('/constancias/{constancia}', [ConstanciaController::class, 'show']);
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::post('/constancias', [ConstanciaController::class, 'store']);
            Route::delete('/constancias/{constancia}', [ConstanciaController::class, 'destroy']);
        });
    });

    // ---------------------------------------------------------------
    // Tutores: el DIRECTOR gestiona los de su casa y el ADMINISTRADOR (con
    // el área) solo los consulta. Un tutor debe existir antes de poder
    // registrar al alumno que lo tiene asignado (y debe ser de la misma casa).
    // ---------------------------------------------------------------
    Route::middleware('area:tutores')->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR')->group(function () {
            Route::apiResource('tutores', TutorController::class)
                ->only(['index', 'show'])
                ->parameters(['tutores' => 'tutor'])
                ->names('api.tutores');
            Route::delete('/tutores/{id}', [PersonaEstadoController::class, 'baja'])->defaults('tipo', 'tutor')->name('api.tutores.destroy');
            Route::post('/tutores/{id}/reactivar', [PersonaEstadoController::class, 'reactivar'])->defaults('tipo', 'tutor')->name('api.tutores.reactivar');
            Route::get('/tutores/{id}/historial', [PersonaEstadoController::class, 'historial'])->defaults('tipo', 'tutor')->name('api.tutores.historial');
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::apiResource('tutores', TutorController::class)
                ->only(['store', 'update'])
                ->parameters(['tutores' => 'tutor'])
                ->names('api.tutores');
        });
    });

    // ---------------------------------------------------------------
    // Alumnos: ADMINISTRADOR (con el área)/DIRECTOR/MAESTRO pueden ver (el
    // ADMINISTRADOR todos, el DIRECTOR los de su casa, el MAESTRO solo los
    // inscritos en sus cursos); solo DIRECTOR los registra (en su casa) o
    // edita. Un ALUMNO consulta sus propios datos vía /api/me, no aquí.
    // ---------------------------------------------------------------
    Route::middleware('area:alumnos')->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO')->group(function () {
            Route::get('/alumnos', [AlumnoController::class, 'index']);
            Route::get('/alumnos/{alumno}', [AlumnoController::class, 'show']);
            Route::get('/alumnos/{id}/historial', [PersonaEstadoController::class, 'historial'])->defaults('tipo', 'alumno')->name('api.alumnos.historial');
        });
        Route::middleware('role:ADMINISTRADOR,DIRECTOR')->group(function () {
            Route::delete('/alumnos/{id}', [PersonaEstadoController::class, 'baja'])->defaults('tipo', 'alumno')->name('api.alumnos.destroy');
            Route::post('/alumnos/{id}/reactivar', [PersonaEstadoController::class, 'reactivar'])->defaults('tipo', 'alumno')->name('api.alumnos.reactivar');
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::post('/alumnos', [AlumnoController::class, 'store']);
            Route::match(['put', 'patch'], '/alumnos/{alumno}', [AlumnoController::class, 'update']);
        });
    });

    // ---------------------------------------------------------------
    // Maestros: solo DIRECTOR administra (acotado a su propia casa,
    // validado en el controlador); ADMINISTRADOR (con el área)/DIRECTOR/
    // MAESTRO/ALUMNO pueden consultarlos (para ver quién imparte cada curso).
    // ---------------------------------------------------------------
    Route::middleware('area:maestros')->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO,ALUMNO')->group(function () {
            Route::get('/maestros', [MaestroController::class, 'index']);
            Route::get('/maestros/{maestro}', [MaestroController::class, 'show']);
        });
        Route::middleware('role:ADMINISTRADOR,DIRECTOR')->group(function () {
            Route::delete('/maestros/{id}', [PersonaEstadoController::class, 'baja'])->defaults('tipo', 'maestro')->name('api.maestros.destroy');
            Route::post('/maestros/{id}/reactivar', [PersonaEstadoController::class, 'reactivar'])->defaults('tipo', 'maestro')->name('api.maestros.reactivar');
            Route::get('/maestros/{id}/historial', [PersonaEstadoController::class, 'historial'])->defaults('tipo', 'maestro')->name('api.maestros.historial');
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::post('/maestros', [MaestroController::class, 'store']);
            Route::match(['put', 'patch'], '/maestros/{maestro}', [MaestroController::class, 'update']);
        });
        // Documentos del maestro: son sensibles (INE, comprobante de domicilio),
        // así que ni siquiera un ALUMNO autenticado puede listarlos/descargarlos.
        Route::middleware('role:DIRECTOR,MAESTRO')
            ->get('/maestros/{maestro}/documentos/{campo}', [MaestroController::class, 'documento']);
        // Restablecer contraseña: exclusivo de DIRECTOR (mismo alcance que el
        // resto de la gestión de maestros).
        Route::middleware('role:DIRECTOR')
            ->post('/maestros/{maestro}/restablecer-contrasena', [MaestroController::class, 'restablecerContrasena']);
    });

    // ---------------------------------------------------------------
    // Estadísticas: cifras globales exclusivas de ADMINISTRADOR; las que
    // son "por casa" las puede ver también el DIRECTOR (acotado a la suya).
    // ---------------------------------------------------------------
    Route::prefix('estadisticas')->middleware(['oculto:estadisticas', 'area:estadisticas'])->group(function () {
        Route::middleware('role:ADMINISTRADOR')->group(function () {
            Route::get('/generales', [EstadisticaController::class, 'generales']);
            Route::get('/alumnos-por-disciplina', [EstadisticaController::class, 'alumnosPorDisciplina']);
            Route::get('/alumnos-por-grupo-indigena', [EstadisticaController::class, 'alumnosPorGrupoIndigena']);
        });

        Route::middleware('role:ADMINISTRADOR,DIRECTOR')->group(function () {
            Route::get('/recaudacion-por-casa', [EstadisticaController::class, 'recaudacionPorCasa']);
            Route::get('/recaudacion-por-casa-periodo', [EstadisticaController::class, 'recaudacionPorCasaPeriodo']);
            Route::get('/alumnos-activos-por-casa', [EstadisticaController::class, 'alumnosActivosPorCasa']);
            Route::get('/cursos-por-casa', [EstadisticaController::class, 'cursosPorCasa']);
            Route::get('/constancias-por-casa', [EstadisticaController::class, 'constanciasPorCasa']);
            Route::get('/maestros-por-casa', [EstadisticaController::class, 'maestrosPorCasa']);
            Route::get('/recaudacion-por-rango-fechas', [EstadisticaController::class, 'recaudacionPorRangoFechas']);
            Route::get('/recaudacion-mensual', [EstadisticaController::class, 'recaudacionMensual']);
            Route::get('/top-cursos', [EstadisticaController::class, 'topCursos']);
            Route::get('/casas/{idCasa}', [EstadisticaController::class, 'estadisticasCasa']);
        });

        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO')->group(function () {
            Route::get('/asistencia-por-curso', [EstadisticaController::class, 'asistenciaPorCurso']);
        });
    });

    // ---------------------------------------------------------------
    // Directores: ADMINISTRADOR con el área. Administradores: solo el
    // administrador general.
    // ---------------------------------------------------------------
    Route::middleware('role:ADMINISTRADOR')->group(function () {
        // Nombradas con prefijo api. para no chocar con las rutas del panel
        // web (routes/web.php), que usan los mismos nombres REST por defecto.
        Route::middleware('area:directores')->group(function () {
            Route::apiResource('directores', DirectorController::class)
                ->except(['destroy'])
                ->parameters(['directores' => 'director'])
                ->names('api.directores');
            Route::delete('/directores/{id}', [PersonaEstadoController::class, 'baja'])->defaults('tipo', 'director')->name('api.directores.destroy');
            Route::post('/directores/{id}/reactivar', [PersonaEstadoController::class, 'reactivar'])->defaults('tipo', 'director')->name('api.directores.reactivar');
            Route::get('/directores/{id}/historial', [PersonaEstadoController::class, 'historial'])->defaults('tipo', 'director')->name('api.directores.historial');
            Route::post('/directores/{director}/restablecer-contrasena', [DirectorController::class, 'restablecerContrasena']);
        });

        Route::middleware('admin.general')->group(function () {
            Route::apiResource('administradores', AdministradorController::class)
                ->except(['destroy'])
                ->parameters(['administradores' => 'administrador'])
                ->names('api.administradores');
            Route::delete('/administradores/{id}', [PersonaEstadoController::class, 'baja'])->defaults('tipo', 'administrador')->name('api.administradores.destroy');
            Route::post('/administradores/{id}/reactivar', [PersonaEstadoController::class, 'reactivar'])->defaults('tipo', 'administrador')->name('api.administradores.reactivar');
            Route::get('/administradores/{id}/historial', [PersonaEstadoController::class, 'historial'])->defaults('tipo', 'administrador')->name('api.administradores.historial');
            Route::post('/administradores/{administrador}/restablecer-contrasena', [AdministradorController::class, 'restablecerContrasena']);
        });
    });
});
