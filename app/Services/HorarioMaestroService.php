<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\Maestro;
use App\Services\Concerns\ComparaHorarios;
use Illuminate\Validation\ValidationException;

/**
 * Evita los choques de horario de los maestros: un curso ACTIVO no puede
 * coincidir con otro curso ACTIVO del mismo maestro que comparta algún día,
 * con horarios que se enciman y fechas de curso que se enciman.
 */
class HorarioMaestroService
{
    use ComparaHorarios;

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
}
