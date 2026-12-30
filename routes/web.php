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
 * - Las personas (administradores, directores, maestros, alumnos y tutores) ya
 *   no se borran: "Dar de baja" (la ruta .destroy) las pone en INACTIVO con un
 *   motivo y "Reactivar" las vuelve a ACTIVO; lo hace quien antes eliminaba.
 *   Solo el administrador general puede eliminar definitivamente a alguien
 *   dado de baja (rutas personas.eliminar*). El historial de cada persona lo
 *   ven el general, los administradores con el área "Historial de cambios" y
 *   el director para maestros, tutores y alumnos de su casa (se revisa en el
 *   controlador).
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
use App\Http\Controllers\Web\PersonaEstadoController;
use App\Http\Controllers\Web\TutorController;
use App\Support\Persona;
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
            // Carta compromiso del curso (archivo privado; solo quien ve el curso).
            Route::get('/cursos/{curso}/carta-compromiso', [CursoController::class, 'cartaCompromiso'])->name('cursos.carta');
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
                ->only(['store', 'edit', 'update'])
                ->parameters(['tutores' => 'tutor']);
            Route::delete('/tutores/{id}', [PersonaEstadoController::class, 'baja'])->defaults('tipo', 'tutor')->name('tutores.destroy');
            Route::post('/tutores/{id}/reactivar', [PersonaEstadoController::class, 'reactivar'])->defaults('tipo', 'tutor')->name('tutores.reactivar');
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
            Route::delete('/alumnos/{id}', [PersonaEstadoController::class, 'baja'])->defaults('tipo', 'alumno')->name('alumnos.destroy');
            Route::post('/alumnos/{id}/reactivar', [PersonaEstadoController::class, 'reactivar'])->defaults('tipo', 'alumno')->name('alumnos.reactivar');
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
            Route::delete('/maestros/{id}', [PersonaEstadoController::class, 'baja'])->defaults('tipo', 'maestro')->name('maestros.destroy');
            Route::post('/maestros/{id}/reactivar', [PersonaEstadoController::class, 'reactivar'])->defaults('tipo', 'maestro')->name('maestros.reactivar');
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
                ->except(['destroy'])
                ->parameters(['directores' => 'director']);
            Route::delete('/directores/{id}', [PersonaEstadoController::class, 'baja'])->defaults('tipo', 'director')->name('directores.destroy');
            Route::post('/directores/{id}/reactivar', [PersonaEstadoController::class, 'reactivar'])->defaults('tipo', 'director')->name('directores.reactivar');
            Route::post('/directores/{director}/restablecer-contrasena', [DirectorController::class, 'restablecerContrasena'])
                ->name('directores.restablecer');
        });

        Route::middleware('admin.general')->group(function () {
            Route::resource('administradores', AdministradorController::class)
                ->except(['destroy'])
                ->parameters(['administradores' => 'administrador']);
            Route::delete('/administradores/{id}', [PersonaEstadoController::class, 'baja'])->defaults('tipo', 'administrador')->name('administradores.destroy');
            Route::post('/administradores/{id}/reactivar', [PersonaEstadoController::class, 'reactivar'])->defaults('tipo', 'administrador')->name('administradores.reactivar');
            Route::post('/administradores/{administrador}/restablecer-contrasena', [AdministradorController::class, 'restablecerContrasena'])
                ->name('administradores.restablecer');
        });

        Route::middleware('area:modificaciones')
            ->get('/modificaciones', [ModificacionController::class, 'index'])->name('modificaciones.index');

        // Eliminar definitivamente a una persona dada de baja: solo el
        // administrador general (también se revisa en el controlador).
        Route::middleware('admin.general')->group(function () {
            Route::get('/eliminar-definitivo/{tipo}/{id}', [PersonaEstadoController::class, 'confirmarEliminacion'])
                ->whereIn('tipo', array_keys(Persona::TIPOS))->name('personas.eliminar.confirmar');
            Route::delete('/eliminar-definitivo/{tipo}/{id}', [PersonaEstadoController::class, 'eliminar'])
                ->whereIn('tipo', array_keys(Persona::TIPOS))->name('personas.eliminar');
        });
    });

    // PDF del historial de una persona (quién puede verlo se revisa en el controlador).
    Route::get('/historial/{tipo}/{id}/pdf', [PersonaEstadoController::class, 'historialPdf'])
        ->whereIn('tipo', array_keys(Persona::TIPOS))->name('historial.pdf');

    // -------------------------------------------------------------
    // Inscripciones. Al inscribir, el DIRECTOR puede registrar también el
    // pago ("Registrar pago"), si la sección Pagos está visible. Si el alumno
    // se había retirado del curso, el DIRECTOR reactiva su inscripción
    // (POST .../reactivar) en lugar de crear otra.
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
            Route::post('/inscripciones/{inscripcion}/reactivar', [InscripcionController::class, 'reactivar'])->name('inscripciones.reactivar');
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
