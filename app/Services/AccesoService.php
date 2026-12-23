<?php

namespace App\Services;

use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;

/**
 * Centraliza las reglas de "alcance" por rol:
 * - ADMINISTRADOR: acceso total.
 * - DIRECTOR: solo los recursos de su propia casa de cultura.
 * - MAESTRO: solo sus propios cursos (y lo que cuelga de ellos).
 * - ALUMNO: solo su propia información.
 */
class AccesoService
{
    /**
     * Indica si el usuario tiene rol ADMINISTRADOR.
     */
    public function esAdministrador(Usuario $usuario): bool
    {
        return $usuario->rol === 'ADMINISTRADOR';
    }

    /**
     * Indica si el usuario tiene rol DIRECTOR.
     */
    public function esDirector(Usuario $usuario): bool
    {
        return $usuario->rol === 'DIRECTOR';
    }

    /**
     * Indica si el usuario tiene rol MAESTRO.
     */
    public function esMaestro(Usuario $usuario): bool
    {
        return $usuario->rol === 'MAESTRO';
    }

    /**
     * Indica si el usuario tiene rol ALUMNO.
     */
    public function esAlumno(Usuario $usuario): bool
    {
        return $usuario->rol === 'ALUMNO';
    }

    /**
     * Id de la casa de cultura que dirige el usuario, o null si no es director o no tiene casa.
     */
    public function casaDelDirector(Usuario $usuario): ?int
    {
        return $usuario->director?->id_casa_cultura;
    }

    /**
     * ADMINISTRADOR accede a todas las casas; DIRECTOR solo a la suya; los demás a ninguna.
     */
    public function puedeAccederCasa(Usuario $usuario, int $idCasaCultura): bool
    {
        if ($this->esAdministrador($usuario)) {
            return true;
        }

        if ($this->esDirector($usuario)) {
            return $this->casaDelDirector($usuario) === $idCasaCultura;
        }

        return false;
    }

    /**
     * ADMINISTRADOR accede a todo; DIRECTOR a los cursos de su casa; MAESTRO a
     * los que imparte; ALUMNO puede consultar cursos.
     */
    public function puedeAccederCurso(Usuario $usuario, Curso $curso): bool
    {
        if ($this->esAdministrador($usuario)) {
            return true;
        }

        if ($this->esDirector($usuario)) {
            return $this->casaDelDirector($usuario) === $curso->id_casa_cultura;
        }

        if ($this->esMaestro($usuario)) {
            return $curso->id_maestro === $usuario->id_usuario;
        }

        // Un ALUMNO puede ver (solo lectura) cualquier curso del catálogo.
        return $this->esAlumno($usuario);
    }

    /**
     * Acota una consulta de cursos a los que el usuario puede ver. Para un rol
     * sin acceso devuelve una consulta vacía (1 = 0).
     */
    public function filtrarCursosPorRol(Builder $query, Usuario $usuario): Builder
    {
        if ($this->esAdministrador($usuario) || $this->esAlumno($usuario)) {
            return $query;
        }

        if ($this->esDirector($usuario)) {
            return $query->where('id_casa_cultura', $this->casaDelDirector($usuario));
        }

        if ($this->esMaestro($usuario)) {
            return $query->where('id_maestro', $usuario->id_usuario);
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * ADMINISTRADOR accede a todas; ALUMNO solo a las suyas; DIRECTOR a las de
     * cursos de su casa; MAESTRO a las de sus cursos.
     */
    public function puedeAccederInscripcion(Usuario $usuario, Inscripcion $inscripcion): bool
    {
        if ($this->esAdministrador($usuario)) {
            return true;
        }

        if ($this->esAlumno($usuario)) {
            return $inscripcion->id_alumno === $usuario->id_usuario;
        }

        $curso = $inscripcion->curso ?? Curso::find($inscripcion->id_curso);

        if (! $curso) {
            return false;
        }

        if ($this->esDirector($usuario)) {
            return $this->casaDelDirector($usuario) === $curso->id_casa_cultura;
        }

        if ($this->esMaestro($usuario)) {
            return $curso->id_maestro === $usuario->id_usuario;
        }

        return false;
    }

    /**
     * Acota una consulta de inscripciones a las que el usuario puede ver. Para un
     * rol sin acceso devuelve una consulta vacía (1 = 0).
     */
    public function filtrarInscripcionesPorRol(Builder $query, Usuario $usuario): Builder
    {
        if ($this->esAdministrador($usuario)) {
            return $query;
        }

        if ($this->esAlumno($usuario)) {
            return $query->where('id_alumno', $usuario->id_usuario);
        }

        if ($this->esDirector($usuario)) {
            $idCasa = $this->casaDelDirector($usuario);

            return $query->whereHas('curso', fn ($q) => $q->where('id_casa_cultura', $idCasa));
        }

        if ($this->esMaestro($usuario)) {
            return $query->whereHas('curso', fn ($q) => $q->where('id_maestro', $usuario->id_usuario));
        }

        return $query->whereRaw('1 = 0');
    }
}
