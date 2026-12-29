<?php

namespace App\Services;

use App\Models\Modificacion;
use App\Models\Usuario;
use Illuminate\Support\Str;

/**
 * Registra en la bitácora de auditoría (tabla modificacion) quién hizo un
 * cambio, qué acción fue, sobre qué tipo de registro y cuál (id_registro),
 * para mostrar el historial general y el de cada persona.
 */
class RegistroModificacionService
{
    /** Largo máximo de la descripción (columna VARCHAR(1000)). */
    private const LARGO_DESCRIPCION = 1000;

    /**
     * Agrega un registro a la bitácora con el usuario que hizo el cambio, la
     * acción (CREAR, ACTUALIZAR, BAJA o ELIMINAR), la entidad, una descripción
     * y, si se conoce, el id del registro afectado. El nombre de quien lo hizo
     * se guarda también (ver Models/Concerns/GuardaNombreDeUsuario).
     */
    public function registrar(Usuario $usuario, string $accion, string $entidad, string $descripcion, ?int $idRegistro = null): void
    {
        Modificacion::create([
            'id_usuario' => $usuario->id_usuario,
            'nombre_usuario' => $usuario->nombreCompleto(),
            'accion' => $accion,
            'entidad' => $entidad,
            'id_registro' => $idRegistro,
            'descripcion' => Str::limit($descripcion, self::LARGO_DESCRIPCION - 3),
        ]);
    }
}
