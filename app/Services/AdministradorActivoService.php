<?php

namespace App\Services;

use App\Models\Administrador;
use App\Models\Usuario;

/**
 * Reglas para no dejar el sistema sin administradores: el administrador
 * general no se puede desactivar ni eliminar, un administrador no puede
 * desactivarse a sí mismo, y no se puede desactivar ni eliminar al último
 * administrador ACTIVO. Llamar dentro de DB::transaction.
 */
class AdministradorActivoService
{
    public const MENSAJE_DESACTIVARSE = 'No puede desactivar su propio usuario.';

    public const MENSAJE_ULTIMO_ACTIVO = 'No se puede desactivar ni eliminar al último administrador activo.';

    public const MENSAJE_GENERAL = 'El administrador general no se puede desactivar ni eliminar.';

    /**
     * Motivo por el que $actor no puede poner en INACTIVO a $administrador,
     * o null si sí puede (o si el administrador ya estaba inactivo).
     */
    public function motivoParaNoDesactivar(Administrador $administrador, Usuario $actor): ?string
    {
        if ($administrador->es_general) {
            return self::MENSAJE_GENERAL;
        }

        if ($administrador->usuario->estado !== 'ACTIVO') {
            return null;
        }

        if ($administrador->id_administrador === $actor->id_usuario) {
            return self::MENSAJE_DESACTIVARSE;
        }

        return $this->esElUltimoActivo($administrador) ? self::MENSAJE_ULTIMO_ACTIVO : null;
    }

    /**
     * Motivo por el que no se puede eliminar a $administrador (por ser el
     * general o el último activo), o null si sí se puede.
     */
    public function motivoParaNoEliminar(Administrador $administrador): ?string
    {
        if ($administrador->es_general) {
            return self::MENSAJE_GENERAL;
        }

        if ($administrador->usuario->estado !== 'ACTIVO') {
            return null;
        }

        return $this->esElUltimoActivo($administrador) ? self::MENSAJE_ULTIMO_ACTIVO : null;
    }

    /**
     * Indica si el administrador es el único administrador activo. Bloquea las
     * filas consultadas (lockForUpdate) para que dos peticiones simultáneas no
     * puedan dejar el sistema sin administradores.
     */
    private function esElUltimoActivo(Administrador $administrador): bool
    {
        // Bloquea a los demás administradores activos para que dos bajas
        // simultáneas no dejen el sistema sin ninguno.
        return Usuario::where('rol', 'ADMINISTRADOR')
            ->where('estado', 'ACTIVO')
            ->where('id_usuario', '!=', $administrador->id_administrador)
            ->lockForUpdate()
            ->doesntExist();
    }
}
