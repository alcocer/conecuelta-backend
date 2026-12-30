<?php

namespace App\Services\Concerns;

use App\Models\Curso;
use Illuminate\Support\Carbon;

/**
 * Comparación de horarios de cursos, compartida por los choques del maestro
 * (HorarioMaestroService) y del alumno (HorarioAlumnoService): dos cursos
 * chocan si comparten algún día de clase, sus horas se enciman y sus fechas
 * se enciman.
 */
trait ComparaHorarios
{
    /** Formas en plural de los días, para el mensaje ("los sábados"). */
    private const PLURAL = [
        'LUNES' => 'lunes', 'MARTES' => 'martes', 'MIERCOLES' => 'miércoles', 'JUEVES' => 'jueves',
        'VIERNES' => 'viernes', 'SABADO' => 'sábados', 'DOMINGO' => 'domingos',
    ];

    /**
     * Las fechas de los dos cursos se enciman. Una fecha que falta se toma
     * como abierta (sin inicio o sin fin).
     */
    private function fechasSeEnciman(array $curso, Curso $otro): bool
    {
        $inicio = $this->fecha($curso['fecha_inicio'] ?? null);
        $fin = $this->fecha($curso['fecha_fin'] ?? null);
        $otroInicio = $this->fecha($otro->fecha_inicio);
        $otroFin = $this->fecha($otro->fecha_fin);

        return ($inicio === null || $otroFin === null || $inicio <= $otroFin)
            && ($fin === null || $otroInicio === null || $fin >= $otroInicio);
    }

    /** "los lunes y miércoles de 16:00 a 18:00", para los mensajes. */
    private function horarioEnTexto(Curso $curso): string
    {
        return 'los '.$this->diasEnTexto($curso->dias).' de '
            .substr($this->hora($curso->hora_inicio), 0, 5).' a '.substr($this->hora($curso->hora_fin), 0, 5);
    }

    /** "lunes, miércoles y viernes". */
    private function diasEnTexto(array $dias): string
    {
        $nombres = array_map(fn ($dia) => self::PLURAL[$dia], $dias);
        $ultimo = array_pop($nombres);

        return $nombres === [] ? $ultimo : implode(', ', $nombres).' y '.$ultimo;
    }

    /** Hora como HH:MM:SS para compararla, o null si no hay o no es válida. */
    private function hora(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $valor)->format('H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    /** Fecha como AAAA-MM-DD, o null si no hay. */
    private function fecha(mixed $valor): ?string
    {
        return ($valor === null || $valor === '') ? null : Carbon::parse($valor)->toDateString();
    }
}
