<?php

namespace App\Models\Concerns;

use App\Models\Usuario;

/**
 * Guarda, al crear el registro, el nombre de la persona que lo hizo (quien
 * registró el cambio, recibió el pago o firmó el reconocimiento). Así el
 * historial sigue diciendo quién fue aunque esa persona se elimine
 * definitivamente y su id quede en NULL.
 *
 * El modelo define COLUMNA_USUARIO, COLUMNA_NOMBRE y la relación RELACION_USUARIO.
 */
trait GuardaNombreDeUsuario
{
    public static function bootGuardaNombreDeUsuario(): void
    {
        static::creating(function ($modelo) {
            $id = $modelo->{static::COLUMNA_USUARIO};
            if ($id !== null && blank($modelo->{static::COLUMNA_NOMBRE})) {
                $modelo->{static::COLUMNA_NOMBRE} = Usuario::find($id)?->nombreCompleto();
            }
        });
    }

    /**
     * Nombre para mostrar: el actual si la persona existe; si se eliminó, el
     * guardado con la etiqueta "(eliminado)"; null si nunca se supo.
     */
    public function nombreDeQuienLoHizo(): ?string
    {
        $usuario = $this->{static::RELACION_USUARIO};
        if ($usuario) {
            return $usuario->nombreCompleto();
        }

        $guardado = $this->{static::COLUMNA_NOMBRE};

        return blank($guardado) ? null : "{$guardado} (eliminado)";
    }
}
