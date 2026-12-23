<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Services\AccesoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Página de inicio del panel con indicadores según el rol del usuario.
 */
class DashboardController extends Controller
{
    /**
     * Recibe el servicio que decide qué registros puede ver cada rol.
     */
    public function __construct(private AccesoService $acceso) {}

    /**
     * Calcula las tarjetas de indicadores: el ADMINISTRADOR ve totales del
     * sistema; el DIRECTOR los de su casa; el MAESTRO los de sus cursos y el
     * ALUMNO los de sus inscripciones.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        $rol = $usuario->rol;
        $stats = [];

        // Administrador: totales de todo el sistema.
        if ($rol === 'ADMINISTRADOR') {
            $stats = [
                ['etiqueta' => 'Casas de cultura', 'valor' => \App\Models\CasaCultura::count()],
                ['etiqueta' => 'Cursos activos', 'valor' => Curso::where('estado', 'ACTIVO')->count()],
                ['etiqueta' => 'Alumnos', 'valor' => Alumno::count()],
                ['etiqueta' => 'Maestros', 'valor' => \App\Models\Maestro::count()],
                ['etiqueta' => 'Reconocimientos emitidos', 'valor' => \App\Models\Constancia::count()],
                ['etiqueta' => 'Total recaudado', 'valor' => '$'.number_format(DB::table('pago')->sum('monto'), 2).' MXN'],
            ];
        } elseif ($rol === 'DIRECTOR') {
            // Director: indicadores solo de su casa.
            $idCasa = $this->acceso->casaDelDirector($usuario);
            $cursosQuery = Curso::where('id_casa_cultura', $idCasa);
            $stats = [
                ['etiqueta' => 'Cursos activos', 'valor' => (clone $cursosQuery)->where('estado', 'ACTIVO')->count()],
                ['etiqueta' => 'Alumnos activos', 'valor' => Inscripcion::whereHas('curso', fn ($q) => $q->where('id_casa_cultura', $idCasa))->where('estado', 'ACTIVA')->distinct('id_alumno')->count('id_alumno')],
                ['etiqueta' => 'Maestros', 'valor' => \App\Models\Maestro::where('id_casa_cultura', $idCasa)->count()],
                ['etiqueta' => 'Recaudado', 'valor' => '$'.number_format(
                    DB::table('pago')->join('inscripcion', 'pago.id_inscripcion', '=', 'inscripcion.id_inscripcion')
                        ->join('curso', 'inscripcion.id_curso', '=', 'curso.id_curso')
                        ->where('curso.id_casa_cultura', $idCasa)->sum('pago.monto'), 2
                ).' MXN'],
            ];
        } elseif ($rol === 'MAESTRO') {
            // Maestro: indicadores de los cursos que imparte.
            $misCursos = Curso::where('id_maestro', $usuario->id_usuario);
            $stats = [
                ['etiqueta' => 'Mis cursos', 'valor' => (clone $misCursos)->count()],
                ['etiqueta' => 'Cursos activos', 'valor' => (clone $misCursos)->where('estado', 'ACTIVO')->count()],
                ['etiqueta' => 'Alumnos inscritos', 'valor' => Inscripcion::whereHas('curso', fn ($q) => $q->where('id_maestro', $usuario->id_usuario))->distinct('id_alumno')->count('id_alumno')],
            ];
        } elseif ($rol === 'ALUMNO') {
            // Alumno: indicadores de sus propias inscripciones.
            $misInscripciones = Inscripcion::where('id_alumno', $usuario->id_usuario);
            $stats = [
                ['etiqueta' => 'Mis inscripciones', 'valor' => (clone $misInscripciones)->count()],
                ['etiqueta' => 'Cursos activos', 'valor' => (clone $misInscripciones)->where('estado', 'ACTIVA')->count()],
                ['etiqueta' => 'Reconocimientos obtenidos', 'valor' => \App\Models\Constancia::whereHas('inscripcion', fn ($q) => $q->where('id_alumno', $usuario->id_usuario))->count()],
            ];
        }

        return view('dashboard.index', compact('stats', 'rol'));
    }
}
