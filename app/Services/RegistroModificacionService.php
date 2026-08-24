<?php

namespace App\Services;

use App\Models\Modificacion;
use App\Models\Usuario;

/**
 * Registra en la bitácora de auditoría (tabla modificacion) quién hizo un
 * cambio, qué acción fue y sobre qué tipo de registro, para poder mostrar
 * el historial en las secciones de administradores/directores.
 */
class RegistroModificacionService
{
    public function registrar(Usuario $usuario, string $accion, string $entidad, string $descripcion): void
    {
        Modificacion::create([
            'id_usuario' => $usuario->id_usuario,
            'accion' => $accion,
            'entidad' => $entidad,
            'descripcion' => $descripcion,
        ]);
    }
}
