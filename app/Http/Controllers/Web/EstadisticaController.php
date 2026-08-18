<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AccesoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EstadisticaController extends Controller
{
    public function __construct(private AccesoService $acceso) {}

    public function index(Request $request)
    {
        $usuario = $request->user();
        $esAdmin = $usuario->rol === 'ADMINISTRADOR';

        if ($esAdmin) {
            $recaudacionPorCasa = DB::select('SELECT * FROM vw_recaudacion_por_casa ORDER BY total_recaudado DESC');
            $alumnosPorDisciplina = DB::select('SELECT * FROM vw_alumnos_por_disciplina');
            $alumnosPorGrupoIndigena = DB::select('SELECT * FROM vw_alumnos_por_grupo_indigena');
        } else {
            $idCasa = $this->acceso->casaDelDirector($usuario);
            $recaudacionPorCasa = DB::select('SELECT * FROM vw_recaudacion_por_casa WHERE id_casa_cultura = ?', [$idCasa]);
            $alumnosPorDisciplina = [];
            $alumnosPorGrupoIndigena = [];
        }

        $cursosPorCasa = $esAdmin
            ? DB::select('SELECT * FROM vw_cursos_por_casa')
            : DB::select('SELECT * FROM vw_cursos_por_casa WHERE id_casa_cultura = ?', [$this->acceso->casaDelDirector($usuario)]);

        $topCursos = DB::select(
            'CALL sp_top_cursos_mas_inscritos(?, ?)',
            [$esAdmin ? null : $this->acceso->casaDelDirector($usuario), 5]
        );

        return view('estadisticas.index', compact(
            'esAdmin', 'recaudacionPorCasa', 'alumnosPorDisciplina', 'alumnosPorGrupoIndigena', 'cursosPorCasa', 'topCursos'
        ));
    }
}
