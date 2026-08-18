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
    public function esAdministrador(Usuario $usuario): bool
    {
        return $usuario->rol === 'ADMINISTRADOR';
    }

    public function esDirector(Usuario $usuario): bool
    {
        return $usuario->rol === 'DIRECTOR';
    }

    public function esMaestro(Usuario $usuario): bool
    {
        return $usuario->rol === 'MAESTRO';
    }

    public function esAlumno(Usuario $usuario): bool
    {
        return $usuario->rol === 'ALUMNO';
    }

    public function casaDelDirector(Usuario $usuario): ?int
    {
        return $usuario->director?->id_casa_cultura;
    }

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
