<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Filtro "Estado: Activos / Inactivos / Todos" de los listados de personas.
 * Por defecto muestra solo los activos.
 */
class FiltroEstado
{
    public const OPCIONES = ['activos' => 'Activos', 'inactivos' => 'Inactivos', 'todos' => 'Todos'];

    public const POR_DEFECTO = 'activos';

    /**
     * Valor elegido ("activos", "inactivos" o "todos"); cualquier otro valor
     * cuenta como el de por defecto. Acepta también ACTIVO/INACTIVO/TODOS (API).
     */
    public static function valor(mixed $valor): string
    {
        $valor = match (mb_strtolower(trim((string) $valor))) {
            'activo', 'activos' => 'activos',
            'inactivo', 'inactivos' => 'inactivos',
            'todo', 'todos' => 'todos',
            default => self::POR_DEFECTO,
        };

        return $valor;
    }

    /**
     * Aplica el filtro. $relacion es la relación que tiene el estado
     * ("usuario") o null si la tabla lo tiene (tutor).
     */
    public static function aplicar(Builder $consulta, string $valor, ?string $relacion = 'usuario'): Builder
    {
        if ($valor === 'todos') {
            return $consulta;
        }

        $estado = $valor === 'inactivos' ? 'INACTIVO' : 'ACTIVO';

        return $relacion === null
            ? $consulta->where($consulta->getModel()->getTable().'.estado', $estado)
            : $consulta->whereHas($relacion, fn ($q) => $q->where('estado', $estado));
    }
}
