<?php

/*
 * Rutas del panel web (vistas Blade con sesión).
 *
 * - Las rutas públicas son solo las de inicio de sesión.
 * - Las demás exigen sesión iniciada ('auth') y un usuario que siga activo
 *   ('activo'). Cada sección limita además los roles con 'role:...' y se
 *   puede ocultar temporalmente con 'oculto:<seccion>' (config/visibilidad.php).
 * - El alcance por registro (qué casa, curso o alumno ve cada quien) lo revisa
 *   cada controlador con AccesoService.
 * - Permisos por área (Fase 4): 'area:<clave>' deja pasar a un ADMINISTRADOR
 *   solo si tiene marcada esa área (PermisoAreaService::AREAS); el
 *   administrador general las tiene todas y los demás roles no se restringen.
 *   En maestros, cursos, tutores, alumnos, inscripciones, pagos, asistencia y
 *   reconocimientos el ADMINISTRADOR solo consulta (listados, fichas y PDF):
 *   altas, cambios y bajas siguen siendo del DIRECTOR.
 * - La sección Administradores es solo del administrador general ('admin.general').
 */

use App\Http\Controllers\Web\AdministradorController;
use App\Http\Controllers\Web\AlumnoController;
use App\Http\Controllers\Web\AsistenciaController;
use App\Http\Controllers\Web\CasaCulturaController;
use App\Http\Controllers\Web\ConstanciaController;
use App\Http\Controllers\Web\CursoController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DirectorController;
use App\Http\Controllers\Web\EstadisticaController;
use App\Http\Controllers\Web\InscripcionController;
use App\Http\Controllers\Web\LoginController;
use App\Http\Controllers\Web\MaestroController;
use App\Http\Controllers\Web\ModificacionController;
use App\Http\Controllers\Web\PagoController;
use App\Http\Controllers\Web\TutorController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::get('/login', [LoginController::class, 'mostrar'])->name('login')->middleware('guest');
Route::post('/login', [LoginController::class, 'login'])->name('login.intentar')->middleware('guest');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout')->middleware('auth');

// Todo lo autenticado exige además que el usuario siga ACTIVO (y, si es
// DIRECTOR, que su cargo no haya vencido); si no, se cierra su sesión.
Route::middleware(['auth', 'activo'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // -------------------------------------------------------------
    // Casas de cultura (ADMIN con el área ve todas; los demás solo la suya)
    // -------------------------------------------------------------
    Route::middleware('area:casas')->group(function () {
        Route::get('/casas-cultura', [CasaCulturaController::class, 'index'])->name('casas.index');
        Route::get('/casas-cultura/{casaCultura}', [CasaCulturaController::class, 'show'])->name('casas.show');
        Route::get('/casas-cultura/{casaCultura}/logotipo', [CasaCulturaController::class, 'logotipo'])->name('casas.logotipo');
        Route::middleware('role:ADMINISTRADOR')->group(function () {
            Route::get('/casas-cultura-nueva', [CasaCulturaController::class, 'create'])->name('casas.create');
            Route::post('/casas-cultura', [CasaCulturaController::class, 'store'])->name('casas.store');
            Route::delete('/casas-cultura/{casaCultura}', [CasaCulturaController::class, 'destroy'])->name('casas.destroy');
        });
        Route::middleware('role:ADMINISTRADOR,DIRECTOR')->group(function () {
            Route::get('/casas-cultura/{casaCultura}/editar', [CasaCulturaController::class, 'edit'])->name('casas.edit');
            Route::put('/casas-cultura/{casaCultura}', [CasaCulturaController::class, 'update'])->name('casas.update');
            Route::post('/casas-cultura/{casaCultura}/logotipo', [CasaCulturaController::class, 'subirLogotipo'])->name('casas.logotipo.subir');
        });
    });

    // -------------------------------------------------------------
    // Cursos: el ADMINISTRADOR con el área solo consulta; el DIRECTOR
    // administra los de su casa.
    // -------------------------------------------------------------
    Route::middleware('area:cursos')->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO,ALUMNO')->group(function () {
            Route::get('/cursos', [CursoController::class, 'index'])->name('cursos.index');
            Route::get('/cursos/{curso}', [CursoController::class, 'show'])->name('cursos.show');
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::get('/cursos-nuevo', [CursoController::class, 'create'])->name('cursos.create');
            Route::post('/cursos', [CursoController::class, 'store'])->name('cursos.store');
            Route::get('/cursos/{curso}/editar', [CursoController::class, 'edit'])->name('cursos.edit');
            Route::put('/cursos/{curso}', [CursoController::class, 'update'])->name('cursos.update');
            Route::delete('/cursos/{curso}', [CursoController::class, 'destroy'])->name('cursos.destroy');
        });
    });

    // -------------------------------------------------------------
    // Tutores: el DIRECTOR ve y gestiona los de su casa; el ADMINISTRADOR
    // con el área solo los consulta (de todas las casas).
    // -------------------------------------------------------------
    Route::middleware('area:tutores')->group(function () {
        Route::middleware('role:DIRECTOR')->group(function () {
            // "create" debe registrarse antes de la ruta "show" (más abajo):
            // si no, /tutores/create se interpretaría como el {tutor} del show.
            Route::get('/tutores/create', [TutorController::class, 'create'])->name('tutores.create');
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            // Debe registrarse antes de la ruta "show": si no, "buscar-alumno"
            // se interpretaría como el {tutor} del show.
            Route::get('/tutores/buscar-alumno', [TutorController::class, 'buscarAlumno'])->name('tutores.buscarAlumno');
        });
        Route::middleware('role:ADMINISTRADOR,DIRECTOR')->group(function () {
            Route::get('/tutores/{tutor}/foto', [TutorController::class, 'foto'])->name('tutores.foto');
            Route::resource('tutores', TutorController::class)
                ->only(['index', 'show'])
                ->parameters(['tutores' => 'tutor']);
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::post('/tutores/{tutor}/foto', [TutorController::class, 'subirFoto'])->name('tutores.foto.subir');
            Route::resource('tutores', TutorController::class)
                ->only(['store', 'edit', 'update', 'destroy'])
                ->parameters(['tutores' => 'tutor']);
        });
    });

    // -------------------------------------------------------------
    // Alumnos: el DIRECTOR ve los de su casa, el MAESTRO solo los inscritos
    // en sus cursos y el ADMINISTRADOR con el área los consulta todos.
    // -------------------------------------------------------------
    Route::middleware('area:alumnos')->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO')->group(function () {
            Route::get('/alumnos', [AlumnoController::class, 'index'])->name('alumnos.index');
            Route::get('/alumnos/{alumno}', [AlumnoController::class, 'show'])->name('alumnos.show');
            Route::get('/alumnos/{alumno}/foto', [AlumnoController::class, 'foto'])->name('alumnos.foto');
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::get('/alumnos-nuevo', [AlumnoController::class, 'create'])->name('alumnos.create');
            Route::post('/alumnos', [AlumnoController::class, 'store'])->name('alumnos.store');
            Route::get('/alumnos/{alumno}/editar', [AlumnoController::class, 'edit'])->name('alumnos.edit');
            Route::put('/alumnos/{alumno}', [AlumnoController::class, 'update'])->name('alumnos.update');
            Route::delete('/alumnos/{alumno}', [AlumnoController::class, 'destroy'])->name('alumnos.destroy');
            Route::post('/alumnos/{alumno}/foto', [AlumnoController::class, 'subirFoto'])->name('alumnos.foto.subir');
        });
    });

    // -------------------------------------------------------------
    // Maestros: el ADMINISTRADOR con el área solo consulta listados y fichas
    // (no sus documentos); el DIRECTOR administra los de su casa.
    // -------------------------------------------------------------
    Route::middleware('area:maestros')->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO,ALUMNO')->group(function () {
            Route::get('/maestros', [MaestroController::class, 'index'])->name('maestros.index');
            Route::get('/maestros/{maestro}', [MaestroController::class, 'show'])->name('maestros.show');
            Route::get('/maestros/{maestro}/foto', [MaestroController::class, 'foto'])->name('maestros.foto');
        });
        Route::middleware('role:DIRECTOR,MAESTRO')
            ->get('/maestros/{maestro}/documentos/{campo}', [MaestroController::class, 'documento'])->name('maestros.documento');
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::get('/maestros-nuevo', [MaestroController::class, 'create'])->name('maestros.create');
            Route::post('/maestros', [MaestroController::class, 'store'])->name('maestros.store');
            Route::get('/maestros/{maestro}/editar', [MaestroController::class, 'edit'])->name('maestros.edit');
            Route::post('/maestros/{maestro}', [MaestroController::class, 'update'])->name('maestros.update');
            Route::delete('/maestros/{maestro}', [MaestroController::class, 'destroy'])->name('maestros.destroy');
            Route::post('/maestros/{maestro}/foto', [MaestroController::class, 'subirFoto'])->name('maestros.foto.subir');
        });
        Route::middleware('role:DIRECTOR')
            ->post('/maestros/{maestro}/restablecer-contrasena', [MaestroController::class, 'restablecerContrasena'])
            ->name('maestros.restablecer');
    });

    // -------------------------------------------------------------
    // Directores e Historial de cambios (ADMINISTRADOR con el área) y
    // Administradores (solo el administrador general)
    // -------------------------------------------------------------
    Route::middleware('role:ADMINISTRADOR')->group(function () {
        Route::middleware('area:directores')->group(function () {
            Route::resource('directores', DirectorController::class)
                ->except(['show'])
                ->parameters(['directores' => 'director']);
            Route::post('/directores/{director}/restablecer-contrasena', [DirectorController::class, 'restablecerContrasena'])
                ->name('directores.restablecer');
        });

        Route::middleware('admin.general')->group(function () {
            Route::resource('administradores', AdministradorController::class)
                ->except(['show'])
                ->parameters(['administradores' => 'administrador']);
            Route::post('/administradores/{administrador}/restablecer-contrasena', [AdministradorController::class, 'restablecerContrasena'])
                ->name('administradores.restablecer');
        });

        Route::middleware('area:modificaciones')
            ->get('/modificaciones', [ModificacionController::class, 'index'])->name('modificaciones.index');
    });

    // -------------------------------------------------------------
    // Inscripciones
    // -------------------------------------------------------------
    Route::middleware(['oculto:inscripciones', 'area:inscripciones'])->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO,ALUMNO')->group(function () {
            Route::get('/inscripciones', [InscripcionController::class, 'index'])->name('inscripciones.index');
            Route::get('/inscripciones/{inscripcion}', [InscripcionController::class, 'show'])->name('inscripciones.show');
        });
        Route::middleware('role:ADMINISTRADOR,DIRECTOR')
            ->get('/inscripciones/{inscripcion}/comprobante', [InscripcionController::class, 'comprobante'])->name('inscripciones.comprobante');
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::get('/inscripciones-nueva', [InscripcionController::class, 'create'])->name('inscripciones.create');
            Route::post('/inscripciones', [InscripcionController::class, 'store'])->name('inscripciones.store');
            Route::put('/inscripciones/{inscripcion}', [InscripcionController::class, 'update'])->name('inscripciones.update');
            Route::delete('/inscripciones/{inscripcion}', [InscripcionController::class, 'destroy'])->name('inscripciones.destroy');
        });
    });

    // -------------------------------------------------------------
    // Pagos
    // -------------------------------------------------------------
    Route::middleware(['oculto:pagos', 'area:pagos'])->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO,ALUMNO')
            ->get('/pagos', [PagoController::class, 'index'])->name('pagos.index');
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::get('/pagos-nuevo', [PagoController::class, 'create'])->name('pagos.create');
            Route::post('/pagos', [PagoController::class, 'store'])->name('pagos.store');
            Route::delete('/pagos/{pago}', [PagoController::class, 'destroy'])->name('pagos.destroy');
        });
    });

    // -------------------------------------------------------------
    // Asistencia
    // -------------------------------------------------------------
    Route::middleware(['oculto:asistencia', 'area:asistencia'])->group(function () {
        // El ADMINISTRADOR con el área consulta la lista y su PDF; pasar
        // lista sigue siendo del DIRECTOR y el MAESTRO.
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO')->group(function () {
            Route::get('/asistencia', [AsistenciaController::class, 'index'])->name('asistencia.index');
            Route::get('/asistencia/pdf', [AsistenciaController::class, 'pdf'])->name('asistencia.pdf');
        });
        Route::middleware('role:DIRECTOR,MAESTRO')->group(function () {
            Route::get('/asistencia/tomar', [AsistenciaController::class, 'tomar'])->name('asistencia.tomar');
            Route::post('/asistencia', [AsistenciaController::class, 'guardar'])->name('asistencia.guardar');
        });
    });

    // -------------------------------------------------------------
    // Constancias
    // -------------------------------------------------------------
    Route::middleware(['oculto:constancias', 'area:constancias'])->group(function () {
        Route::middleware('role:ADMINISTRADOR,DIRECTOR,MAESTRO,ALUMNO')->group(function () {
            Route::get('/constancias', [ConstanciaController::class, 'index'])->name('constancias.index');
            Route::get('/constancias/{constancia}', [ConstanciaController::class, 'show'])->name('constancias.show');
        });
        Route::middleware('role:DIRECTOR')->group(function () {
            Route::get('/constancias-nueva', [ConstanciaController::class, 'create'])->name('constancias.create');
            Route::post('/constancias', [ConstanciaController::class, 'store'])->name('constancias.store');
            Route::delete('/constancias/{constancia}', [ConstanciaController::class, 'destroy'])->name('constancias.destroy');
        });
    });

    // -------------------------------------------------------------
    // Estadísticas
    // -------------------------------------------------------------
    Route::middleware(['oculto:estadisticas', 'role:ADMINISTRADOR,DIRECTOR', 'area:estadisticas'])
        ->get('/estadisticas', [EstadisticaController::class, 'index'])->name('estadisticas.index');
});
