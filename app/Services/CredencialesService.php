<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Support\Str;

/**
 * Genera credenciales de acceso internas para usuarios que no las capturan
 * ellos mismos en un formulario. Se usa para los ALUMNOS: no tienen acceso
 * al sistema, pero la tabla `usuario` exige usuario_login y contrasena
 * (NOT NULL/UNIQUE) porque comparte esa tabla con los otros roles.
 */
class CredencialesService
{
    /**
     * Arma un login nombre.apellido-xxxxx (5 caracteres al azar) y repite hasta
     * encontrar uno que no exista en la tabla usuario.
     */
    public function generarLoginUnico(string $nombre, string $apellido): string
    {
        $base = Str::slug($nombre.'.'.$apellido, '.');
        $base = $base !== '' ? $base : 'alumno';

        do {
            $login = $base.'-'.Str::lower(Str::random(5));
        } while (Usuario::where('usuario_login', $login)->exists());

        return $login;
    }

    /**
     * Genera una contraseña aleatoria de 32 caracteres (nadie la usa: el alumno no inicia sesión).
     */
    public function generarContrasenaAleatoria(): string
    {
        return Str::random(32);
    }
}
