<?php

namespace App\Services;

use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\Usuario;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Registro del pago único de una inscripción. Lo usan el módulo de Pagos y
 * "Nueva inscripción" (inscribir y cobrar en un solo paso), en web y API,
 * para que las reglas sean las mismas: fecha válida, método obligatorio,
 * monto igual al costo acordado y un solo pago por inscripción.
 */
class RegistroPagoService
{
    public const METODOS = ['EFECTIVO', 'TRANSFERENCIA', 'DEPOSITO'];

    public const MENSAJE_BECA_COMPLETA = 'Con beca completa (costo acordado de $0) no se registra pago.';

    public const MENSAJE_SIN_PERMISO = 'No tiene permiso para registrar pagos.';

    public const MENSAJE_FECHA_FUTURA = 'La fecha de pago no puede ser futura.';

    public function __construct(
        private CobroInscripcionService $cobro,
        private RegistroModificacionService $modificaciones,
        private PermisoAreaService $areas,
    ) {}

    /**
     * Reglas de validación de los campos del pago. $prefijo es "pago." cuando
     * los campos vienen dentro de la inscripción. $conMonto: el módulo de
     * Pagos recibe el monto; en la API de inscripciones se toma del costo
     * acordado. $conRecibo: la API acepta un número de recibo propio. La
     * fecha de pago no puede ser posterior a hoy (hora de México, la zona
     * de config/app.php); sus mensajes están en mensajes().
     */
    public function reglas(string $prefijo = '', bool $conMonto = true, bool $conRecibo = false): array
    {
        $reglas = [
            $prefijo.'fecha_pago' => 'required|date|before_or_equal:today',
            $prefijo.'metodo_pago' => 'required|in:'.implode(',', self::METODOS),
        ];

        if ($conMonto) {
            $reglas[$prefijo.'monto'] = 'required|numeric|min:0.01';
        }

        if ($conRecibo) {
            $reglas[$prefijo.'numero_recibo'] = 'nullable|string|max:30|unique:pago,numero_recibo';
        }

        return $reglas;
    }

    /** Mensajes de las reglas del pago, con el mismo $prefijo de reglas(). */
    public function mensajes(string $prefijo = ''): array
    {
        return [$prefijo.'fecha_pago.before_or_equal' => self::MENSAJE_FECHA_FUTURA];
    }

    /**
     * Indica si el usuario puede registrar pagos: el DIRECTOR (solo él tiene
     * las rutas para hacerlo), con la sección de Pagos visible y, si fuera
     * administrador, con el área "Pagos".
     */
    public function puedeRegistrar(Usuario $usuario): bool
    {
        return $usuario->rol === 'DIRECTOR'
            && ! in_array('pagos', config('visibilidad.ocultas', []), true)
            && $this->areas->tieneArea($usuario, 'pagos');
    }

    /**
     * Rechaza el pago de una inscripción con beca completa (costo acordado 0).
     */
    public function exigirCosto(string $costoAcordado, string $campo = 'pago'): void
    {
        if ((int) round(((float) $costoAcordado) * 100) === 0) {
            throw ValidationException::withMessages([$campo => self::MENSAJE_BECA_COMPLETA]);
        }
    }

    /**
     * Registra el pago: bloquea la inscripción (para que no entren dos pagos a
     * la vez), revisa que no esté pagada y que el monto sea su costo acordado
     * (si no se envía monto se toma ese costo), crea el pago y lo suma a
     * inscripcion.monto_pagado. Llamar dentro de una transacción. Con
     * $prefijo, los errores se devuelven en los campos "pago.*".
     */
    public function registrar(Inscripcion $inscripcion, array $datos, Usuario $actor, string $prefijo = ''): Pago
    {
        $bloqueada = Inscripcion::whereKey($inscripcion->id_inscripcion)->lockForUpdate()->first();
        $monto = $datos['monto'] ?? $bloqueada->costo_acordado;

        try {
            $this->cobro->validarPagoNuevo($bloqueada, $monto);
        } catch (ValidationException $e) {
            if ($prefijo === '') {
                throw $e;
            }
            $errores = [];
            foreach ($e->errors() as $campo => $mensajes) {
                $errores[$prefijo.($campo === 'id_inscripcion' ? 'monto' : $campo)] = $mensajes;
            }
            throw ValidationException::withMessages($errores);
        }

        $pago = Pago::create([
            'id_inscripcion' => $bloqueada->id_inscripcion,
            'fecha_pago' => $datos['fecha_pago'],
            'monto' => $monto,
            'metodo_pago' => $datos['metodo_pago'],
            // Si no se envía número de recibo, se genera REC-<fecha>-<6 caracteres>.
            'numero_recibo' => $datos['numero_recibo'] ?? ('REC-'.date('Ymd').'-'.Str::upper(Str::random(6))),
            'id_usuario_recibio' => $actor->id_usuario,
        ]);

        Inscripcion::whereKey($bloqueada->id_inscripcion)->increment('monto_pagado', $monto);

        return $pago;
    }

    /**
     * Anota el pago en la bitácora.
     */
    public function anotarEnBitacora(Usuario $actor, Pago $pago, string $folio): void
    {
        $this->modificaciones->registrar($actor, 'CREAR', 'Pago', "Registró un pago de \${$pago->monto} para la inscripción folio {$folio}.");
    }
}
