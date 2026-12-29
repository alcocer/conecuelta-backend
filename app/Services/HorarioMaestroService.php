<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\Maestro;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Evita los choques de horario de los maestros: un curso ACTIVO no puede
 * coincidir con otro curso ACTIVO del mismo maestro que comparta algún día,
 * con horarios que se enciman y fechas de curso que se enciman.
 */
class HorarioMaestroService
{
    /** Formas en plural de los días, para el mensaje ("los sábados"). */
    private const PLURAL = [
        'LUNES' => 'lunes', 'MARTES' => 'martes', 'MIERCOLES' => 'miércoles', 'JUEVES' => 'jueves',
        'VIERNES' => 'viernes', 'SABADO' => 'sábados', 'DOMINGO' => 'domingos',
    ];

    /**
     * Rechaza el curso (con su estado, maestro, fechas y horas ya como
     * quedarían al guardarlo) si choca con otro curso ACTIVO del mismo
     * maestro. $idCurso es el curso que se edita (null al crear). Llamar
     * dentro de una transacción: bloquea al maestro para que no entren dos
     * cursos que choquen al mismo tiempo. El error va en "id_maestro".
     */
    public function exigirSinChoque(array $curso, array $dias, ?int $idCurso = null): void
    {
        $inicio = $this->hora($curso['hora_inicio'] ?? null);
        $fin = $this->hora($curso['hora_fin'] ?? null);

        // Sin días u horario completo no hay con qué comparar.
        if (($curso['estado'] ?? 'ACTIVO') !== 'ACTIVO' || $dias === [] || $inicio === null || $fin === null || empty($curso['id_maestro'])) {
            return;
        }

        Maestro::whereKey($curso['id_maestro'])->lockForUpdate()->first();

        $otros = Curso::where('id_maestro', $curso['id_maestro'])
            ->where('estado', 'ACTIVO')
            ->when($idCurso, fn ($q) => $q->whereKeyNot($idCurso))
            ->whereHas('diasDeClase', fn ($q) => $q->whereIn('dia', $dias))
            ->orderBy('id_curso')
            ->get();

        foreach ($otros as $otro) {
            $otroInicio = $this->hora($otro->hora_inicio);
            $otroFin = $this->hora($otro->hora_fin);

            if ($otroInicio === null || $otroFin === null) {
                continue;
            }

            $horasSeEnciman = $inicio < $otroFin && $fin > $otroInicio;

            if ($horasSeEnciman && $this->fechasSeEnciman($curso, $otro)) {
                throw ValidationException::withMessages([
                    'id_maestro' => "El maestro ya tiene el curso {$otro->nombre_curso} los {$this->diasEnTexto($otro->dias)} de "
                        .substr($otroInicio, 0, 5).' a '.substr($otroFin, 0, 5).'.',
                ]);
            }
        }
    }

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
