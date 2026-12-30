<?php

namespace App\Services;

use App\Models\Inscripcion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Volver a poner ACTIVA una inscripción RETIRADA (botón "Reactivar
 * inscripción" de Nueva inscripción, la ruta .../reactivar de la API y el
 * cambio de estado de la inscripción). Respeta las mismas reglas que una
 * inscripción nueva: curso activo, cupo disponible y sin choque con el
 * horario del alumno. El pago, si lo tenía, se conserva.
 */
class ReactivacionInscripcionService
{
    public const MENSAJE_SOLO_RETIRADA = 'Solo se puede reactivar una inscripción retirada.';

    public const MENSAJE_YA_INSCRITO = 'Este alumno ya está inscrito en este curso.';

    public function __construct(
        private CupoCursoService $cupo,
        private HorarioAlumnoService $horario,
    ) {}

    /** La inscripción del alumno en ese curso (en cualquier estado), si la hay. */
    public function existenteDe(int $idAlumno, int $idCurso): ?Inscripcion
    {
        return Inscripcion::where('id_alumno', $idAlumno)->where('id_curso', $idCurso)->first();
    }

    /** "Este alumno se retiró de este curso el 15/03/2027. Puedes reactivar su inscripción." */
    public static function mensajeRetirada(Inscripcion $inscripcion): string
    {
        $cuando = $inscripcion->fecha_retiro ? ' el '.Carbon::parse($inscripcion->fecha_retiro)->format('d/m/Y') : '';

        return "Este alumno se retiró de este curso{$cuando}. Puedes reactivar su inscripción.";
    }

    /**
     * Rechaza la reactivación si el curso no está activo, si no hay lugar o
     * si choca con el horario del alumno. Llamar dentro de una transacción
     * (el cupo y el choque bloquean el curso y al alumno). El error va en $campo.
     */
    public function exigirReglas(Inscripcion $inscripcion, string $campo = 'estado'): void
    {
        $curso = $inscripcion->curso()->first();

        if ($curso->estado !== 'ACTIVO') {
            throw ValidationException::withMessages([$campo => "El curso {$curso->nombre_curso} no está activo; no se puede reactivar la inscripción."]);
        }

        $this->cupo->exigirLugar((int) $curso->id_curso, $campo);
        $this->horario->exigirSinChoque($curso, (int) $inscripcion->id_alumno, $campo, $inscripcion->id_inscripcion);
    }

    /** Pone la inscripción RETIRADA otra vez en ACTIVA, con las reglas de exigirReglas(). */
    public function reactivar(Inscripcion $inscripcion): Inscripcion
    {
        return DB::transaction(function () use ($inscripcion) {
            $inscripcion = Inscripcion::whereKey($inscripcion->id_inscripcion)->lockForUpdate()->firstOrFail();

            if ($inscripcion->estado !== 'RETIRADA') {
                throw ValidationException::withMessages(['estado' => self::MENSAJE_SOLO_RETIRADA]);
            }

            $this->exigirReglas($inscripcion);
            $inscripcion->update(['estado' => 'ACTIVA', 'fecha_retiro' => null]);

            return $inscripcion;
        });
    }

    /**
     * Datos de un cambio de estado: al retirarla se guarda la fecha de hoy y
     * al volver a ACTIVA se vacía.
     */
    public static function conFechaDeRetiro(Inscripcion $inscripcion, array $data): array
    {
        $nuevo = $data['estado'] ?? null;

        if ($nuevo === 'RETIRADA' && $inscripcion->estado !== 'RETIRADA') {
            $data['fecha_retiro'] = today()->toDateString();
        } elseif ($nuevo === 'ACTIVA') {
            $data['fecha_retiro'] = null;
        }

        return $data;
    }
}
