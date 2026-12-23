<?php

namespace App\Models\Concerns;

/**
 * Mantiene las columnas nombre/apellido_paterno/apellido_materno del
 * modelo (administrador, director, maestro o alumno) siempre iguales a
 * las del usuario relacionado, cada vez que el registro se crea o se
 * actualiza. Los datos "reales" siguen viviendo en usuario; esto solo
 * mantiene una copia sincronizada en la tabla del rol.
 */
trait SincronizaNombreConUsuario
{
    /**
     * Laravel llama a este método al iniciar el modelo (convención boot<NombreDelTrait>).
     * Registra el evento "saving", que antes de cada guardado copia el nombre y
     * los apellidos desde el usuario relacionado.
     */
    protected static function bootSincronizaNombreConUsuario(): void
    {
        static::saving(function ($modelo) {
            $usuario = $modelo->usuario;

            if ($usuario) {
                $modelo->nombre = $usuario->nombre;
                $modelo->apellido_paterno = $usuario->apellido_paterno;
                $modelo->apellido_materno = $usuario->apellido_materno;
            }
        });
    }
}
