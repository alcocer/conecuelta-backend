<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccesoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Expone las vistas y procedimientos almacenados de conecuelta_estadisticas.sql
 * como endpoints JSON. Un DIRECTOR siempre queda acotado a su propia casa de
 * cultura; las cifras globales del sistema son exclusivas de ADMINISTRADOR.
 */
class EstadisticaController extends Controller
{
    /**
     * Recibe el servicio que decide qué registros puede ver cada rol.
     */
    public function __construct(private AccesoService $acceso) {}

    /**
     * Totales generales del sistema (procedimiento sp_estadisticas_generales). Solo ADMINISTRADOR.
     */
    public function generales()
    {
        return $this->llamarProcedimiento('CALL sp_estadisticas_generales()')[0][0] ?? [];
    }

    /**
     * Total recaudado por casa de cultura (vista vw_recaudacion_por_casa).
     */
    public function recaudacionPorCasa(Request $request)
    {
        return $this->consultaVistaPorCasa($request, 'vw_recaudacion_por_casa');
    }

    /**
     * Recaudación por casa y periodo (vista vw_recaudacion_por_casa_periodo).
     */
    public function recaudacionPorCasaPeriodo(Request $request)
    {
        return $this->consultaVistaPorCasa($request, 'vw_recaudacion_por_casa_periodo');
    }

    /**
     * Alumnos con inscripción activa por casa (vista vw_alumnos_activos_por_casa).
     */
    public function alumnosActivosPorCasa(Request $request)
    {
        return $this->consultaVistaPorCasa($request, 'vw_alumnos_activos_por_casa');
    }

    /**
     * Número de cursos por casa (vista vw_cursos_por_casa).
     */
    public function cursosPorCasa(Request $request)
    {
        return $this->consultaVistaPorCasa($request, 'vw_cursos_por_casa');
    }

    /**
     * Constancias emitidas por casa (vista vw_constancias_por_casa).
     */
    public function constanciasPorCasa(Request $request)
    {
        return $this->consultaVistaPorCasa($request, 'vw_constancias_por_casa');
    }

    /**
     * Maestros por casa (vista vw_maestros_por_casa).
     */
    public function maestrosPorCasa(Request $request)
    {
        return $this->consultaVistaPorCasa($request, 'vw_maestros_por_casa');
    }

    /**
     * Alumnos por disciplina artística, a nivel global (vista vw_alumnos_por_disciplina).
     */
    public function alumnosPorDisciplina()
    {
        return DB::select('SELECT * FROM vw_alumnos_por_disciplina');
    }

    /**
     * Alumnos por grupo indígena, a nivel global (vista vw_alumnos_por_grupo_indigena).
     */
    public function alumnosPorGrupoIndigena()
    {
        return DB::select('SELECT * FROM vw_alumnos_por_grupo_indigena');
    }

    /**
     * Porcentaje de asistencia por curso. El ADMINISTRADOR ve todos; los demás
     * roles solo los cursos que les permite AccesoService (los ids van como
     * parámetros, nunca concatenados).
     */
    public function asistenciaPorCurso(Request $request)
    {
        $usuario = $request->user();
        $query = \App\Models\Curso::query();
        $query = $this->acceso->filtrarCursosPorRol($query, $usuario);
        $idsCurso = $query->pluck('id_curso');

        if ($usuario->rol === 'ADMINISTRADOR') {
            return DB::select('SELECT * FROM vw_asistencia_por_curso');
        }

        if ($idsCurso->isEmpty()) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, $idsCurso->count(), '?'));

        return DB::select("SELECT * FROM vw_asistencia_por_curso WHERE id_curso IN ($placeholders)", $idsCurso->all());
    }

    /**
     * Recaudación entre dos fechas (sp_recaudacion_por_rango_fechas); al DIRECTOR solo le llega su casa.
     */
    public function recaudacionPorRangoFechas(Request $request)
    {
        $data = $request->validate([
            'fecha_inicio' => 'required|date',
            'fecha_fin' => 'required|date|after_or_equal:fecha_inicio',
        ]);

        $filas = $this->llamarProcedimiento(
            'CALL sp_recaudacion_por_rango_fechas(?, ?)',
            [$data['fecha_inicio'], $data['fecha_fin']]
        )[0] ?? [];

        return $this->filtrarPorCasaSiDirector($request->user(), $filas);
    }

    /**
     * Recaudación mes por mes de un año (sp_recaudacion_mensual); al DIRECTOR solo le llega su casa.
     */
    public function recaudacionMensual(Request $request)
    {
        $data = $request->validate([
            'anio' => 'required|integer|min:2000|max:2100',
        ]);

        $filas = $this->llamarProcedimiento(
            'CALL sp_recaudacion_mensual(?)',
            [$data['anio']]
        )[0] ?? [];

        return $this->filtrarPorCasaSiDirector($request->user(), $filas);
    }

    /**
     * Resumen completo de una casa (sp_estadisticas_casa): datos de la casa,
     * cursos por estado, alumnos activos, maestros, recaudación y constancias.
     * El DIRECTOR solo puede pedir la suya.
     */
    public function estadisticasCasa(Request $request, int $idCasa)
    {
        if (! $this->acceso->puedeAccederCasa($request->user(), $idCasa)) {
            return response()->json(['message' => 'No tiene permisos sobre esta casa de cultura.'], 403);
        }

        $resultados = $this->llamarProcedimiento('CALL sp_estadisticas_casa(?)', [$idCasa]);

        return [
            'casa' => $resultados[0][0] ?? null,
            'cursos_por_estado' => $resultados[1] ?? [],
            'alumnos_activos' => $resultados[2][0]['total_alumnos_activos'] ?? 0,
            'maestros' => $resultados[3][0] ?? null,
            'recaudacion_total' => $resultados[4][0]['total_recaudado'] ?? 0,
            'constancias_emitidas' => $resultados[5][0]['total_constancias'] ?? 0,
        ];
    }

    /**
     * Cursos con más inscritos (sp_top_cursos_mas_inscritos). El DIRECTOR siempre
     * queda limitado a su casa; el límite por defecto es 5.
     */
    public function topCursos(Request $request)
    {
        $data = $request->validate([
            'id_casa_cultura' => 'nullable|integer|exists:casa_cultura,id_casa_cultura',
            'limite' => 'nullable|integer|min:1|max:50',
        ]);

        $usuario = $request->user();
        $idCasa = $data['id_casa_cultura'] ?? null;

        if ($usuario->rol === 'DIRECTOR') {
            $idCasa = $this->acceso->casaDelDirector($usuario);
        } elseif ($idCasa !== null && ! $this->acceso->puedeAccederCasa($usuario, $idCasa)) {
            return response()->json(['message' => 'No tiene permisos sobre esa casa de cultura.'], 403);
        }

        $filas = $this->llamarProcedimiento(
            'CALL sp_top_cursos_mas_inscritos(?, ?)',
            [$idCasa, $data['limite'] ?? 5]
        );

        return $filas[0] ?? [];
    }

    /**
     * Trae una vista por casa completa (ADMIN) o solo la fila de su propia
     * casa (DIRECTOR).
     */
    private function consultaVistaPorCasa(Request $request, string $vista)
    {
        $usuario = $request->user();

        if ($usuario->rol === 'ADMINISTRADOR') {
            return DB::select("SELECT * FROM {$vista}");
        }

        $idCasa = $this->acceso->casaDelDirector($usuario);

        return DB::select("SELECT * FROM {$vista} WHERE id_casa_cultura = ?", [$idCasa]);
    }

    /**
     * Si el usuario es DIRECTOR, deja solo las filas de su casa de cultura;
     * para otros roles devuelve las filas sin cambios.
     */
    private function filtrarPorCasaSiDirector($usuario, array $filas): array
    {
        if ($usuario->rol !== 'DIRECTOR') {
            return $filas;
        }

        $idCasa = $this->acceso->casaDelDirector($usuario);

        return array_values(array_filter($filas, fn ($fila) => ($fila['id_casa_cultura'] ?? null) === $idCasa));
    }

    /**
     * Ejecuta un CALL a un procedimiento almacenado y devuelve TODOS sus
     * result sets como arrays asociativos. Es necesario recorrer con
     * nextRowset() porque un CALL en MySQL siempre deja un result set extra
     * de estado que hay que consumir antes de poder usar la conexión de nuevo.
     */
    private function llamarProcedimiento(string $sql, array $bindings = []): array
    {
        $pdo = DB::connection()->getPdo();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($bindings);

        $resultados = [];

        do {
            try {
                $resultados[] = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\PDOException) {
                // Este rowset no trae filas (p. ej. el status final del CALL); se ignora.
            }
        } while ($stmt->nextRowset());

        $stmt->closeCursor();

        return $resultados;
    }
}
