<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CasaCultura;
use App\Services\AccesoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reporte web de estadísticas a partir de las vistas y procedimientos de
 * conecuelta_estadisticas.sql (ADMINISTRADOR y DIRECTOR).
 */
class EstadisticaController extends Controller
{
    /**
     * Recibe el servicio que decide qué registros puede ver cada rol.
     */
    public function __construct(private AccesoService $acceso) {}

    /**
     * Arma el reporte: el ADMINISTRADOR ve el general o filtra una casa; el
     * DIRECTOR siempre ve solo la suya. Incluye recaudación, cursos por casa y
     * los 5 cursos con más inscritos.
     */
    public function index(Request $request)
    {
        $usuario = $request->user();
        $esAdmin = $usuario->rol === 'ADMINISTRADOR';

        $casas = $esAdmin ? CasaCultura::orderBy('nombre')->get(['id_casa_cultura', 'nombre']) : collect();

        if ($esAdmin) {
            // El administrador puede ver el reporte general o filtrarlo a una sola casa de cultura.
            $idCasaFiltro = $request->filled('id_casa_cultura') ? $request->integer('id_casa_cultura') : null;
            if ($idCasaFiltro && ! $casas->contains('id_casa_cultura', $idCasaFiltro)) {
                $idCasaFiltro = null;
            }
        } else {
            // El director solo puede ver (e imprimir) la casa de cultura que dirige.
            $idCasaFiltro = $this->acceso->casaDelDirector($usuario);
        }

        $casaFiltro = $idCasaFiltro
            ? ($esAdmin ? $casas->firstWhere('id_casa_cultura', $idCasaFiltro) : CasaCultura::find($idCasaFiltro))
            : null;

        if ($idCasaFiltro) {
            $recaudacionPorCasa = DB::select('SELECT * FROM vw_recaudacion_por_casa WHERE id_casa_cultura = ?', [$idCasaFiltro]);
            $cursosPorCasa = DB::select('SELECT * FROM vw_cursos_por_casa WHERE id_casa_cultura = ?', [$idCasaFiltro]);
        } else {
            $recaudacionPorCasa = DB::select('SELECT * FROM vw_recaudacion_por_casa ORDER BY total_recaudado DESC');
            $cursosPorCasa = DB::select('SELECT * FROM vw_cursos_por_casa');
        }

        // Los alumnos por disciplina / grupo indígena son estadísticas globales
        // (las vistas no distinguen casa de cultura), por lo que solo se muestran
        // en el reporte general del administrador.
        if ($esAdmin && ! $idCasaFiltro) {
            $alumnosPorDisciplina = DB::select('SELECT * FROM vw_alumnos_por_disciplina');
            $alumnosPorGrupoIndigena = DB::select('SELECT * FROM vw_alumnos_por_grupo_indigena');
        } else {
            $alumnosPorDisciplina = [];
            $alumnosPorGrupoIndigena = [];
        }

        $topCursos = DB::select('CALL sp_top_cursos_mas_inscritos(?, ?)', [$idCasaFiltro, 5]);

        return view('estadisticas.index', compact(
            'esAdmin', 'casas', 'idCasaFiltro', 'casaFiltro',
            'recaudacionPorCasa', 'alumnosPorDisciplina', 'alumnosPorGrupoIndigena', 'cursosPorCasa', 'topCursos'
        ));
    }
}
