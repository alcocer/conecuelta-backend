<?php

namespace App\Services;

use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Maestro;
use App\Models\Tutor;
use App\Models\Usuario;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Centraliza las reglas de "alcance" por rol:
 * - ADMINISTRADOR: acceso total.
 * - DIRECTOR: solo los recursos de su propia casa de cultura. Una casa nunca
 *   ve datos de otra (tutores, alumnos, cursos, inscripciones, pagos,
 *   asistencias, reconocimientos ni maestros).
 * - MAESTRO: solo sus propios cursos (y lo que cuelga de ellos).
 * - ALUMNO: solo su propia información y los cursos de su casa.
 */
class AccesoService
{
    public const MENSAJE_CURP_OTRA_CASA = 'Este CURP ya está registrado en otra casa de cultura.';

    public const MENSAJE_CURP_REPETIDO = 'Este CURP ya está registrado.';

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
        $id = $usuario->director?->id_casa_cultura;

        return $id === null ? null : (int) $id;
    }

    /**
     * Casa de cultura a la que pertenece el usuario según su rol: la que dirige
     * (DIRECTOR), donde trabaja (MAESTRO) o donde está registrado (ALUMNO).
     * Null para ADMINISTRADOR o si no tiene casa.
     */
    public function casaDelUsuario(Usuario $usuario): ?int
    {
        $id = match ($usuario->rol) {
            'DIRECTOR' => $usuario->director?->id_casa_cultura,
            'MAESTRO' => $usuario->maestro?->id_casa_cultura,
            'ALUMNO' => $usuario->alumno?->id_casa_cultura,
            default => null,
        };

        return $id === null ? null : (int) $id;
    }

    /**
     * Compara dos ids de casa; un id nulo nunca coincide (un registro viejo sin
     * casa no lo ve ningún director).
     */
    private function mismaCasa(?int $idCasaUsuario, mixed $idCasaRegistro): bool
    {
        return $idCasaUsuario !== null && $idCasaRegistro !== null && $idCasaUsuario === (int) $idCasaRegistro;
    }

    /**
     * Deja en la consulta solo los registros de la casa indicada en la columna
     * dada; si no hay casa, la consulta queda vacía (nunca "where columna is null").
     */
    private function soloDeLaCasa(Builder $query, ?int $idCasa, string $columna = 'id_casa_cultura'): Builder
    {
        return $idCasa === null ? $query->whereRaw('1 = 0') : $query->where($columna, $idCasa);
    }

    // ---------------------------------------------------------------------
    // Casas de cultura
    // ---------------------------------------------------------------------

    /**
     * Permiso de gestión sobre una casa: ADMINISTRADOR todas; DIRECTOR solo la
     * suya; los demás ninguna.
     */
    public function puedeAccederCasa(Usuario $usuario, int $idCasaCultura): bool
    {
        if ($this->esAdministrador($usuario)) {
            return true;
        }

        if ($this->esDirector($usuario)) {
            return $this->mismaCasa($this->casaDelDirector($usuario), $idCasaCultura);
        }

        return false;
    }

    /**
     * Permiso de consulta sobre una casa: ADMINISTRADOR todas; cualquier otro rol
     * solo la casa a la que pertenece.
     */
    public function puedeVerCasa(Usuario $usuario, int $idCasaCultura): bool
    {
        return $this->esAdministrador($usuario)
            || $this->mismaCasa($this->casaDelUsuario($usuario), $idCasaCultura);
    }

    /**
     * Acota una consulta de casas de cultura a las que el usuario puede ver.
     */
    public function filtrarCasasPorRol(Builder $query, Usuario $usuario): Builder
    {
        if ($this->esAdministrador($usuario)) {
            return $query;
        }

        return $this->soloDeLaCasa($query, $this->casaDelUsuario($usuario));
    }

    /**
     * Casa que se asigna a un tutor o alumno nuevo: el DIRECTOR siempre lo
     * registra en su propia casa (aunque mande otra); el ADMINISTRADOR usa la
     * que eligió. Cualquier otro rol no puede asignar casa (null).
     */
    public function casaParaNuevoRegistro(Usuario $usuario, mixed $idCasaElegida): ?int
    {
        if ($this->esDirector($usuario)) {
            return $this->casaDelDirector($usuario);
        }

        if ($this->esAdministrador($usuario) && $idCasaElegida !== null && $idCasaElegida !== '') {
            return (int) $idCasaElegida;
        }

        return null;
    }

    // ---------------------------------------------------------------------
    // Tutores
    // ---------------------------------------------------------------------

    /**
     * ADMINISTRADOR ve todos los tutores; DIRECTOR solo los de su casa.
     */
    public function filtrarTutoresPorRol(Builder $query, Usuario $usuario): Builder
    {
        if ($this->esAdministrador($usuario)) {
            return $query;
        }

        if ($this->esDirector($usuario)) {
            return $this->soloDeLaCasa($query, $this->casaDelDirector($usuario));
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * ADMINISTRADOR accede a cualquier tutor; DIRECTOR solo a los de su casa.
     */
    public function puedeAccederTutor(Usuario $usuario, Tutor $tutor): bool
    {
        if ($this->esAdministrador($usuario)) {
            return true;
        }

        return $this->esDirector($usuario)
            && $this->mismaCasa($this->casaDelDirector($usuario), $tutor->id_casa_cultura);
    }

    // ---------------------------------------------------------------------
    // Alumnos
    // ---------------------------------------------------------------------

    /**
     * ADMINISTRADOR ve todos; DIRECTOR los registrados en su casa; MAESTRO solo
     * los inscritos en sus propios cursos.
     */
    public function filtrarAlumnosPorRol(Builder $query, Usuario $usuario): Builder
    {
        if ($this->esAdministrador($usuario)) {
            return $query;
        }

        if ($this->esDirector($usuario)) {
            return $this->soloDeLaCasa($query, $this->casaDelDirector($usuario), 'alumno.id_casa_cultura');
        }

        if ($this->esMaestro($usuario)) {
            return $query->whereHas('inscripciones.curso', fn ($q) => $q->where('id_maestro', $usuario->id_usuario));
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Puede ver la ficha del alumno: ADMINISTRADOR siempre; DIRECTOR si el alumno
     * es de su casa; MAESTRO si está inscrito en alguno de sus cursos.
     */
    public function puedeVerAlumno(Usuario $usuario, Alumno $alumno): bool
    {
        if ($this->esAdministrador($usuario)) {
            return true;
        }

        if ($this->esDirector($usuario)) {
            return $this->mismaCasa($this->casaDelDirector($usuario), $alumno->id_casa_cultura);
        }

        if ($this->esMaestro($usuario)) {
            return $alumno->inscripciones()
                ->whereHas('curso', fn ($q) => $q->where('id_maestro', $usuario->id_usuario))
                ->exists();
        }

        return false;
    }

    /**
     * Puede editar, eliminar o inscribir al alumno: ADMINISTRADOR siempre;
     * DIRECTOR solo si el alumno es de su casa.
     */
    public function puedeGestionarAlumno(Usuario $usuario, Alumno $alumno): bool
    {
        if ($this->esAdministrador($usuario)) {
            return true;
        }

        return $this->esDirector($usuario)
            && $this->mismaCasa($this->casaDelDirector($usuario), $alumno->id_casa_cultura);
    }

    /**
     * Puede inscribir al alumno en el curso: tiene que poder gestionar al alumno
     * y el alumno tiene que ser de la misma casa que el curso.
     */
    public function puedeInscribir(Usuario $usuario, Alumno $alumno, Curso $curso): bool
    {
        return $this->puedeGestionarAlumno($usuario, $alumno)
            && $alumno->id_casa_cultura !== null
            && (int) $alumno->id_casa_cultura === (int) $curso->id_casa_cultura;
    }

    // ---------------------------------------------------------------------
    // Maestros
    // ---------------------------------------------------------------------

    /**
     * ADMINISTRADOR ve todos; DIRECTOR los de su casa; MAESTRO solo a sí mismo;
     * ALUMNO los de su casa (para saber quién imparte cada curso).
     */
    public function filtrarMaestrosPorRol(Builder $query, Usuario $usuario): Builder
    {
        if ($this->esAdministrador($usuario)) {
            return $query;
        }

        if ($this->esMaestro($usuario)) {
            return $query->where('maestro.id_maestro', $usuario->id_usuario);
        }

        return $this->soloDeLaCasa($query, $this->casaDelUsuario($usuario), 'maestro.id_casa_cultura');
    }

    /**
     * Mismo criterio que filtrarMaestrosPorRol, para un solo maestro.
     */
    public function puedeVerMaestro(Usuario $usuario, Maestro $maestro): bool
    {
        if ($this->esAdministrador($usuario)) {
            return true;
        }

        if ($this->esMaestro($usuario)) {
            return (int) $maestro->id_maestro === (int) $usuario->id_usuario;
        }

        return $this->mismaCasa($this->casaDelUsuario($usuario), $maestro->id_casa_cultura);
    }

    // ---------------------------------------------------------------------
    // Cursos
    // ---------------------------------------------------------------------

    /**
     * ADMINISTRADOR accede a todo; DIRECTOR a los cursos de su casa; MAESTRO a
     * los que imparte; ALUMNO puede consultar los cursos de su casa.
     */
    public function puedeAccederCurso(Usuario $usuario, Curso $curso): bool
    {
        if ($this->esAdministrador($usuario)) {
            return true;
        }

        if ($this->esDirector($usuario)) {
            return $this->mismaCasa($this->casaDelDirector($usuario), $curso->id_casa_cultura);
        }

        if ($this->esMaestro($usuario)) {
            return (int) $curso->id_maestro === (int) $usuario->id_usuario;
        }

        // Un ALUMNO puede ver (solo lectura) el catálogo de cursos de su casa.
        return $this->esAlumno($usuario)
            && $this->mismaCasa($this->casaDelUsuario($usuario), $curso->id_casa_cultura);
    }

    /**
     * Acota una consulta de cursos a los que el usuario puede ver. Para un rol
     * sin acceso devuelve una consulta vacía (1 = 0).
     */
    public function filtrarCursosPorRol(Builder $query, Usuario $usuario): Builder
    {
        if ($this->esAdministrador($usuario)) {
            return $query;
        }

        if ($this->esDirector($usuario) || $this->esAlumno($usuario)) {
            return $this->soloDeLaCasa($query, $this->casaDelUsuario($usuario), 'curso.id_casa_cultura');
        }

        if ($this->esMaestro($usuario)) {
            return $query->where('curso.id_maestro', $usuario->id_usuario);
        }

        return $query->whereRaw('1 = 0');
    }

    // ---------------------------------------------------------------------
    // Inscripciones (y lo que cuelga de ellas: pagos, asistencias, reconocimientos)
    // ---------------------------------------------------------------------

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
            return (int) $inscripcion->id_alumno === (int) $usuario->id_usuario;
        }

        $curso = $inscripcion->curso ?? Curso::find($inscripcion->id_curso);

        if (! $curso) {
            return false;
        }

        if ($this->esDirector($usuario)) {
            return $this->mismaCasa($this->casaDelDirector($usuario), $curso->id_casa_cultura);
        }

        if ($this->esMaestro($usuario)) {
            return (int) $curso->id_maestro === (int) $usuario->id_usuario;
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

            return $query->whereHas('curso', fn ($q) => $this->soloDeLaCasa($q, $idCasa));
        }

        if ($this->esMaestro($usuario)) {
            return $query->whereHas('curso', fn ($q) => $q->where('id_maestro', $usuario->id_usuario));
        }

        return $query->whereRaw('1 = 0');
    }

    /**
     * Casa con la que queda un tutor o alumno al editarlo: el ADMINISTRADOR puede
     * cambiarla si manda una; el DIRECTOR nunca, se conserva la del registro.
     */
    public function casaAlEditar(Usuario $usuario, mixed $idCasaActual, mixed $idCasaElegida): ?int
    {
        if ($this->esAdministrador($usuario) && $idCasaElegida !== null && $idCasaElegida !== '') {
            return (int) $idCasaElegida;
        }

        return $idCasaActual === null ? null : (int) $idCasaActual;
    }

    /**
     * Regla de validación: el tutor elegido para un alumno tiene que pertenecer a
     * la misma casa de cultura que el alumno y estar activo (un tutor dado de
     * baja solo se acepta si ya era el tutor de ese alumno, $idTutorActual).
     */
    public function reglaTutorDeLaCasa(?int $idCasa, mixed $idTutorActual = null): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($idCasa, $idTutorActual) {
            $tutor = Tutor::find($valor);

            if (! $tutor || ! $this->mismaCasa($idCasa, $tutor->id_casa_cultura)) {
                $fallar('El tutor seleccionado no pertenece a esta casa de cultura.');

                return;
            }

            if ($tutor->estado === 'INACTIVO' && (int) $idTutorActual !== (int) $tutor->id_tutor) {
                $fallar('El tutor seleccionado está dado de baja.');
            }
        };
    }

    /**
     * Regla de validación: el alumno elegido para una inscripción nueva no
     * puede estar dado de baja.
     */
    public function reglaAlumnoActivo(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) {
            if (Usuario::whereKey($valor)->where('estado', 'INACTIVO')->exists()) {
                $fallar('El alumno seleccionado está dado de baja.');
            }
        };
    }

    /**
     * ¿El maestro está activo? (los dados de baja no se asignan a cursos nuevos).
     */
    public function maestroActivo(mixed $idMaestro): bool
    {
        return Usuario::whereKey($idMaestro)->where('rol', 'MAESTRO')->where('estado', 'ACTIVO')->exists();
    }

    // ---------------------------------------------------------------------
    // CURP único en todo el sistema
    // ---------------------------------------------------------------------

    /**
     * Regla de validación: el CURP no puede repetirse en la tabla indicada
     * (alumno o tutor), sin importar la casa. Si ya existe en otra casa, el
     * mensaje lo dice sin revelar ningún dato de esa persona.
     *
     * @param  string  $tabla  'alumno' o 'tutor'
     * @param  string  $llave  PK de la tabla (id_alumno o id_tutor)
     * @param  int|null  $idCasa  casa del registro que se está guardando
     * @param  int|null  $excluir  id del propio registro al editar
     */
    public function reglaCurpUnico(string $tabla, string $llave, ?int $idCasa, ?int $excluir = null): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($tabla, $llave, $idCasa, $excluir) {
            $existente = DB::table($tabla)
                ->whereRaw('UPPER(curp) = ?', [mb_strtoupper(trim((string) $valor))])
                ->when($excluir !== null, fn ($q) => $q->where($llave, '!=', $excluir))
                ->first(['id_casa_cultura']);

            if ($existente === null) {
                return;
            }

            $fallar($this->mismaCasa($idCasa, $existente->id_casa_cultura)
                ? self::MENSAJE_CURP_REPETIDO
                : self::MENSAJE_CURP_OTRA_CASA);
        };
    }
}
