<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Datos laborales de administradores y directores (Fase 4): número de
 * empleado (obligatorio y único dentro de su tabla) y área (texto obligatorio).
 * Un registro viejo que todavía no los tiene no se rompe: se le piden al
 * editarlo.
 */
class DatosLaboralesService
{
    public const MENSAJE_EMPLEADO_REPETIDO = 'Este número de empleado ya está registrado.';

    /**
     * Reglas de numero_empleado y area para la tabla indicada ("administrador"
     * o "director"). $registro es el que se edita (null al crear). En la API,
     * al editar sin mandar el campo se conserva el valor que ya tiene.
     */
    public function reglas(string $tabla, string $llave, ?Model $registro = null): array
    {
        $opcionalSiYaTiene = fn (string $campo) => $registro?->{$campo} ? 'sometimes' : null;

        return [
            'numero_empleado' => array_values(array_filter([
                $opcionalSiYaTiene('numero_empleado'),
                'required', 'string', 'max:30',
                Rule::unique($tabla, 'numero_empleado')->ignore($registro?->{$llave}, $llave),
            ])),
            'area' => array_values(array_filter([
                $opcionalSiYaTiene('area'),
                'required', 'string', 'max:150',
            ])),
        ];
    }

    /**
     * Mensajes en español de esas reglas.
     */
    public function mensajes(): array
    {
        return [
            'numero_empleado.required' => 'El número de empleado es obligatorio.',
            'numero_empleado.unique' => self::MENSAJE_EMPLEADO_REPETIDO,
            'area.required' => 'El área es obligatoria.',
        ];
    }
}
