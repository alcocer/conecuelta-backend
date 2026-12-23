<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\Inscripcion;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de cobro de las inscripciones (Fase 5).
 *
 * - Fecha de inscripción: por defecto la fecha de inicio del curso (hoy si no
 *   tiene) y nunca anterior a esa fecha de inicio.
 * - Costo acordado: con PAGO_COMPLETO es el costo del curso; con BECADO o
 *   DESCUENTO puede ser menor (mínimo 0) pero nunca mayor que el del curso.
 * - Pago en una sola exhibición: cada inscripción tiene un solo pago,
 *   exactamente por el costo acordado. Con costo 0 no se registra pago y la
 *   inscripción ya cuenta como pagada.
 */
class CobroInscripcionService
{
    public const MENSAJE_PAGADA = 'Esta inscripción ya está pagada.';

    public const MENSAJE_COSTO_CON_PAGO = 'No se puede cambiar el costo acordado de una inscripción que ya tiene su pago registrado. Elimine primero el pago.';

    /**
     * Fecha de inscripción que se propone: el inicio del curso o, si no tiene,
     * la fecha de hoy (AAAA-MM-DD).
     */
    public function fechaPorDefecto(Curso $curso): string
    {
        return $curso->fecha_inicio
            ? Carbon::parse($curso->fecha_inicio)->toDateString()
            : now()->toDateString();
    }

    /**
     * Devuelve la fecha de inscripción a guardar (la enviada o la de por
     * defecto) y rechaza una anterior al inicio del curso.
     */
    public function fechaInscripcion(Curso $curso, ?string $enviada): string
    {
        $fecha = $enviada ? Carbon::parse($enviada)->toDateString() : $this->fechaPorDefecto($curso);

        if ($curso->fecha_inicio && $fecha < Carbon::parse($curso->fecha_inicio)->toDateString()) {
            throw ValidationException::withMessages([
                'fecha_inscripcion' => 'La fecha de inscripción no puede ser anterior al inicio del curso ('.Carbon::parse($curso->fecha_inicio)->format('d/m/Y').').',
            ]);
        }

        return $fecha;
    }

    /**
     * Costo acordado según la situación de pago. $enviado es el que mandó el
     * usuario (null si no mandó nada) y $actual el que ya tenía la inscripción
     * al editarla. Lanza error de validación en "costo_acordado" si no cumple.
     */
    public function costoAcordado(Curso $curso, string $situacion, mixed $enviado, ?string $actual = null): string
    {
        $costoCurso = $this->centavos($curso->costo_inscripcion);
        $textoCosto = '$'.number_format($costoCurso / 100, 2);

        if ($situacion === 'PAGO_COMPLETO') {
            if ($enviado !== null && $enviado !== '' && $this->centavos($enviado) !== $costoCurso) {
                throw ValidationException::withMessages([
                    'costo_acordado' => "Con pago completo, el costo acordado debe ser el costo del curso ({$textoCosto}).",
                ]);
            }

            return $this->formato($costoCurso);
        }

        // BECADO o DESCUENTO: el enviado, o el que ya tenía, o el del curso.
        $valor = ($enviado !== null && $enviado !== '') ? $enviado : ($actual ?? $curso->costo_inscripcion);

        if (! is_numeric($valor) || $this->centavos($valor) < 0) {
            throw ValidationException::withMessages(['costo_acordado' => 'El costo acordado debe ser un número de 0 en adelante.']);
        }

        if ($this->centavos($valor) > $costoCurso) {
            throw ValidationException::withMessages([
                'costo_acordado' => "El costo acordado no puede ser mayor que el costo del curso ({$textoCosto}).",
            ]);
        }

        return $this->formato($this->centavos($valor));
    }

    /**
     * Ajusta los datos validados de una edición: si cambia la situación de pago
     * o se manda otro costo acordado, recalcula el costo con las mismas reglas
     * del alta y no deja cambiarlo si la inscripción ya tiene su pago. Si no
     * cambia nada de eso, deja el costo como estaba (aunque el curso haya
     * cambiado de precio después).
     */
    public function datosAlEditar(Inscripcion $inscripcion, array $data): array
    {
        $situacion = $data['situacion_pago'] ?? $inscripcion->situacion_pago;
        $costoEnviado = $data['costo_acordado'] ?? null;
        $cambiaSituacion = $situacion !== $inscripcion->situacion_pago;
        $cambiaCosto = $costoEnviado !== null && $costoEnviado !== ''
            && $this->centavos($costoEnviado) !== $this->centavos($inscripcion->costo_acordado);

        unset($data['costo_acordado']);

        // Al pasar a pago completo, un costo que llega igual al que ya tenía es
        // solo el campo sin tocar: se toma el costo del curso.
        if ($situacion === 'PAGO_COMPLETO' && ! $cambiaCosto) {
            $costoEnviado = null;
        }

        if ($cambiaSituacion || $cambiaCosto) {
            $data['costo_acordado'] = $this->costoAcordado($inscripcion->curso, $situacion, $costoEnviado, $inscripcion->costo_acordado);
            $this->validarCambioDeCosto($inscripcion, $data['costo_acordado']);
        }

        return $data;
    }

    /**
     * Indica si la inscripción ya está pagada: tiene su pago registrado o su
     * costo acordado es 0 (beca completa).
     */
    public function estaPagada(Inscripcion $inscripcion): bool
    {
        return $inscripcion->estaPagada();
    }

    /**
     * Revisa que se pueda registrar el pago: que la inscripción no esté pagada
     * y que el monto sea exactamente el costo acordado. Llamar dentro de una
     * transacción con la inscripción bloqueada (lockForUpdate).
     */
    public function validarPagoNuevo(Inscripcion $inscripcion, mixed $monto): void
    {
        if ($this->estaPagada($inscripcion)) {
            throw ValidationException::withMessages(['id_inscripcion' => self::MENSAJE_PAGADA]);
        }

        $this->validarMonto($inscripcion, $monto);
    }

    /**
     * Revisa que el monto sea exactamente el costo acordado de la inscripción.
     */
    public function validarMonto(Inscripcion $inscripcion, mixed $monto): void
    {
        if ($this->centavos($monto) !== $this->centavos($inscripcion->costo_acordado)) {
            throw ValidationException::withMessages([
                'monto' => 'El pago debe ser exactamente el costo acordado de la inscripción ($'.number_format((float) $inscripcion->costo_acordado, 2).'), en una sola exhibición.',
            ]);
        }
    }

    /**
     * Revisa que un cambio de costo no deje distinto el pago ya registrado.
     */
    public function validarCambioDeCosto(Inscripcion $inscripcion, string $nuevoCosto): void
    {
        if ($this->centavos($nuevoCosto) !== $this->centavos($inscripcion->costo_acordado) && $inscripcion->pagos()->exists()) {
            throw ValidationException::withMessages(['costo_acordado' => self::MENSAJE_COSTO_CON_PAGO]);
        }
    }

    /** Convierte un importe a centavos para compararlo sin errores de redondeo. */
    private function centavos(mixed $importe): int
    {
        return (int) round(((float) $importe) * 100);
    }

    private function formato(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }
}
