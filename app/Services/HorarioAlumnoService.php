<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Services\Concerns\ComparaHorarios;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Evita los choques de horario de los alumnos: no se puede inscribir (ni
 * reactivar la inscripción de) un alumno en un curso si ya tiene otra
 * inscripción ACTIVA en un curso ACTIVO que comparta algún día de clase,
 * con horarios que se enciman y fechas de curso que se enciman. Las
 * inscripciones retiradas o completadas y los cursos no activos no cuentan.
 */
class HorarioAlumnoService
{
    use ComparaHorarios;

    /**
     * Rechaza la inscripción del alumno en $curso si choca con otra de sus
     * inscripciones. $excluir es la inscripción que se reactiva (null al
     * inscribir). Llamar dentro de una transacción: bloquea al alumno para que
     * no entren al mismo tiempo dos inscripciones que choquen. El error va en
     * $campo ("id_curso" al inscribir, "estado" al reactivar).
     */
    public function exigirSinChoque(Curso $curso, int $idAlumno, string $campo = 'id_curso', ?int $excluir = null): void
    {
        Alumno::whereKey($idAlumno)->lockForUpdate()->first();

        $otros = Inscripcion::with('curso')
            ->where('id_alumno', $idAlumno)
            ->where('estado', 'ACTIVA')
            ->where('id_curso', '!=', $curso->id_curso)
            ->when($excluir, fn ($q) => $q->whereKeyNot($excluir))
            ->whereHas('curso', fn ($q) => $q->where('estado', 'ACTIVO'))
            ->orderBy('id_inscripcion')
            ->get()
            ->pluck('curso');

        if ($otro = $this->primerChoque($curso, $otros)) {
            throw ValidationException::withMessages([$campo => $this->mensaje($otro)]);
        }
    }

    /**
     * Para el selector de Nueva inscripción: por cada alumno, los cursos de
     * $cursos que chocan con su horario y el curso con el que chocan
     * ([id_alumno => [id_curso => "Pintura los lunes de 16:00 a 18:00"]]).
     * Solo aparecen los alumnos con algún choque.
     */
    public function cursosQueChocan(Collection $cursos, Collection $alumnos): array
    {
        $porAlumno = Inscripcion::with('curso')
            ->whereIn('id_alumno', $alumnos->pluck('id_alumno'))
            ->where('estado', 'ACTIVA')
            ->whereHas('curso', fn ($q) => $q->where('estado', 'ACTIVO'))
            ->orderBy('id_inscripcion')
            ->get()
            ->groupBy('id_alumno');

        $choques = [];

        foreach ($porAlumno as $idAlumno => $inscripciones) {
            foreach ($cursos as $curso) {
                $otros = $inscripciones->pluck('curso')->where('id_curso', '!=', $curso->id_curso);

                if ($otro = $this->primerChoque($curso, $otros)) {
                    $choques[$idAlumno][$curso->id_curso] = $otro->nombre_curso.' '.$this->horarioEnTexto($otro);
                }
            }
        }

        return $choques;
    }

    /** "El alumno ya está inscrito en Pintura los lunes y miércoles de 16:00 a 18:00." */
    public function mensaje(Curso $otro): string
    {
        return "El alumno ya está inscrito en {$otro->nombre_curso} {$this->horarioEnTexto($otro)}.";
    }

    /** El primero de $otros que choca con $curso, o null. */
    private function primerChoque(Curso $curso, Collection $otros): ?Curso
    {
        foreach ($otros as $otro) {
            if ($this->chocan($curso, $otro)) {
                return $otro;
            }
        }

        return null;
    }

    /** Comparten algún día, sus horas se enciman y sus fechas se enciman. */
    private function chocan(Curso $curso, Curso $otro): bool
    {
        $inicio = $this->hora($curso->hora_inicio);
        $fin = $this->hora($curso->hora_fin);
        $otroInicio = $this->hora($otro->hora_inicio);
        $otroFin = $this->hora($otro->hora_fin);

        // Sin días u horario completo no hay con qué comparar.
        if ($inicio === null || $fin === null || $otroInicio === null || $otroFin === null
            || array_intersect($curso->dias, $otro->dias) === []) {
            return false;
        }

        return $inicio < $otroFin && $fin > $otroInicio
            && $this->fechasSeEnciman(['fecha_inicio' => $curso->fecha_inicio, 'fecha_fin' => $curso->fecha_fin], $otro);
    }
}
