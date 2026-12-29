<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\Inscripcion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Cupo máximo de los cursos. Solo cuentan las inscripciones ACTIVAS (no las
 * RETIRADAS ni las COMPLETADAS) y un cupo vacío significa "sin límite".
 *
 * La revisión al inscribir o reactivar se hace dentro de una transacción con
 * la fila del curso bloqueada (lockForUpdate), para que dos inscripciones al
 * mismo tiempo no pasen del cupo.
 */
class CupoCursoService
{
    /**
     * Inscripciones ACTIVAS del curso.
     */
    public function inscritosActivos(int $idCurso): int
    {
        return Inscripcion::where('id_curso', $idCurso)->where('estado', 'ACTIVA')->count();
    }

    /**
     * Agrega a la consulta de cursos el conteo "inscritos_activos".
     */
    public static function conInscritosActivos(Builder $cursos): Builder
    {
        return $cursos->withCount(['inscripciones as inscritos_activos' => fn ($q) => $q->where('estado', 'ACTIVA')]);
    }

    /**
     * Lugares que quedan (null si el curso no tiene límite). Usa
     * inscritos_activos si la consulta ya lo trae.
     */
    public function lugaresDisponibles(Curso $curso): ?int
    {
        if (blank($curso->cupo_maximo)) {
            return null;
        }

        $inscritos = $curso->inscritos_activos ?? $this->inscritosActivos($curso->id_curso);

        return max(0, (int) $curso->cupo_maximo - (int) $inscritos);
    }

    public static function mensajeLleno(int $cupo): string
    {
        return "Este taller ya alcanzó su cupo máximo de {$cupo} alumnos.";
    }

    public static function mensajeCupoMenor(int $inscritos): string
    {
        return "Ya hay {$inscritos} alumnos inscritos; el cupo no puede ser menor.";
    }

    /**
     * Bloquea la fila del curso y lanza un error de validación en $campo si
     * ya no cabe otra inscripción activa. Llamar dentro de DB::transaction.
     *
     * @throws ValidationException
     */
    public function exigirLugar(int $idCurso, string $campo = 'id_curso'): void
    {
        $curso = Curso::whereKey($idCurso)->lockForUpdate()->firstOrFail();

        if (blank($curso->cupo_maximo)) {
            return;
        }

        if ($this->inscritosActivos($idCurso) >= (int) $curso->cupo_maximo) {
            throw ValidationException::withMessages([$campo => self::mensajeLleno((int) $curso->cupo_maximo)]);
        }
    }

    /**
     * Al editar el curso: bloquea su fila y lanza un error en cupo_maximo si
     * el cupo nuevo es menor que los inscritos activos. Llamar dentro de
     * DB::transaction.
     *
     * @throws ValidationException
     */
    public function exigirCupoSuficiente(int $idCurso, mixed $cupoNuevo): void
    {
        if (blank($cupoNuevo)) {
            return;
        }

        Curso::whereKey($idCurso)->lockForUpdate()->firstOrFail();
        $inscritos = $this->inscritosActivos($idCurso);

        if ((int) $cupoNuevo < $inscritos) {
            throw ValidationException::withMessages(['cupo_maximo' => self::mensajeCupoMenor($inscritos)]);
        }
    }
}
