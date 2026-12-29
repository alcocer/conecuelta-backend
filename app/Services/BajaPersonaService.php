<?php

namespace App\Services;

use App\Models\CasaCultura;
use App\Models\Usuario;
use App\Support\Persona;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bajas y reactivaciones de personas (administrador, director, maestro,
 * alumno y tutor). Dar de baja no borra nada: pone el estado en INACTIVO,
 * guarda la fecha y el motivo, cierra su acceso (tokens de la API; la sesión
 * web la cierra el middleware 'activo') y lo anota en la bitácora como BAJA.
 *
 * Quién puede hacerlo (igual que quien antes eliminaba):
 * - administradores: solo el administrador general;
 * - directores: un ADMINISTRADOR con el área Directores;
 * - maestros, alumnos y tutores: el DIRECTOR de su casa.
 */
class BajaPersonaService
{
    public const MENSAJE_SIN_PERMISO = 'No tiene permisos para dar de baja o reactivar a esta persona.';

    public const MENSAJE_YA_INACTIVA = 'Esta persona ya está dada de baja.';

    public const MENSAJE_YA_ACTIVA = 'Esta persona ya está activa.';

    public const MENSAJE_A_SI_MISMO = 'No puede darse de baja a sí mismo.';

    public const MENSAJE_CARGO_VENCIDO = 'El cargo de este director ya terminó. Actualiza su fecha de fin de cargo antes de reactivarlo.';

    /** Largo máximo del motivo de la baja. */
    public const LARGO_MOTIVO = 500;

    public function __construct(
        private AccesoService $acceso,
        private PermisoAreaService $permisos,
        private AdministradorActivoService $administradoresActivos,
        private AsignacionDirectorService $asignacion,
        private RegistroModificacionService $bitacora,
    ) {}

    /**
     * ¿$actor puede dar de baja o reactivar a esta persona?
     */
    public function puedeGestionar(Usuario $actor, Persona $persona): bool
    {
        return match ($persona->tipo) {
            'administrador' => $this->permisos->esGeneral($actor),
            'director' => $actor->rol === 'ADMINISTRADOR' && $this->permisos->tieneArea($actor, 'directores'),
            default => $this->acceso->esDirector($actor)
                && $persona->idCasa() !== null
                && (int) $this->acceso->casaDelDirector($actor) === $persona->idCasa(),
        };
    }

    /**
     * Regla del motivo al dar de baja con el botón: obligatorio, hasta 500 caracteres.
     */
    public function reglasBaja(): array
    {
        return ['motivo_baja' => 'required|string|max:'.self::LARGO_MOTIVO];
    }

    /**
     * Regla del motivo en el formulario de edición: obligatorio solo cuando
     * el estado pasa de ACTIVO a INACTIVO.
     */
    public function reglasMotivo(?string $estadoActual, mixed $estadoNuevo): array
    {
        $pasaAInactivo = ($estadoActual ?: 'ACTIVO') === 'ACTIVO' && $estadoNuevo === 'INACTIVO';

        return ['motivo_baja' => ($pasaAInactivo ? 'required' : 'nullable').'|string|max:'.self::LARGO_MOTIVO];
    }

    /**
     * Mensajes de validación del motivo.
     */
    public function mensajes(): array
    {
        return [
            'motivo_baja.required' => 'Escribe el motivo de la baja.',
            'motivo_baja.max' => 'El motivo no puede tener más de '.self::LARGO_MOTIVO.' caracteres.',
        ];
    }

    /**
     * Motivo por el que $actor no puede dar de baja a la persona, o null.
     * Llamar dentro de DB::transaction (bloquea a los administradores activos).
     */
    public function motivoParaNoDarDeBaja(Persona $persona, Usuario $actor): ?string
    {
        if ($persona->tipo === 'administrador') {
            $motivo = $this->administradoresActivos->motivoParaNoDesactivar($persona->modelo, $actor);
            if ($motivo !== null) {
                return $motivo;
            }
        }

        if (! $persona->estaActiva()) {
            return self::MENSAJE_YA_INACTIVA;
        }

        if ($persona->usuario()?->id_usuario === $actor->id_usuario) {
            return self::MENSAJE_A_SI_MISMO;
        }

        return null;
    }

    /**
     * Da de baja a la persona. Devuelve el motivo por el que no se pudo, o
     * null si quedó dada de baja.
     */
    public function darDeBaja(Persona $persona, string $motivo, Usuario $actor): ?string
    {
        return DB::transaction(function () use ($persona, $motivo, $actor) {
            $impedimento = $this->motivoParaNoDarDeBaja($persona, $actor);
            if ($impedimento !== null) {
                return $impedimento;
            }

            $persona->registroEstado()->forceFill(['estado' => 'INACTIVO'])->save();
            $this->registrarBaja($persona, $motivo, $actor);

            return null;
        });
    }

    /**
     * Reactiva a la persona respetando las reglas de cada perfil (un solo
     * director activo por casa y cargo no vencido). Devuelve el motivo por el
     * que no se pudo, o null si quedó activa.
     */
    public function reactivar(Persona $persona, Usuario $actor): ?string
    {
        return DB::transaction(function () use ($persona, $actor) {
            if ($persona->estaActiva()) {
                return self::MENSAJE_YA_ACTIVA;
            }

            if ($persona->tipo === 'director') {
                if ($persona->modelo->cargoVencido()) {
                    return self::MENSAJE_CARGO_VENCIDO;
                }
                try {
                    $this->asignacion->exigirCasaSinOtroDirectorActivo($persona->idCasa(), $persona->id());
                } catch (ValidationException) {
                    return AsignacionDirectorService::MENSAJE_CASA_OCUPADA;
                }
            }

            $persona->registroEstado()->forceFill(['estado' => 'ACTIVO'])->save();
            $this->registrarReactivacion($persona, $actor);

            return null;
        });
    }

    /**
     * Completa un cambio de estado hecho desde el formulario de edición (que
     * ya guardó el estado nuevo y validó las reglas): una baja guarda fecha y
     * motivo, cierra el acceso y se anota; una reactivación se anota.
     */
    public function despuesDeCambiarEstado(Persona $persona, string $estadoAnterior, ?string $motivo, Usuario $actor): void
    {
        $estadoNuevo = $persona->registroEstado()->fresh()->estado;

        if ($estadoAnterior === 'ACTIVO' && $estadoNuevo === 'INACTIVO') {
            $persona->registroEstado()->refresh();
            $this->registrarBaja($persona, (string) $motivo, $actor);
        } elseif ($estadoAnterior === 'INACTIVO' && $estadoNuevo === 'ACTIVO') {
            $persona->registroEstado()->refresh();
            $this->registrarReactivacion($persona, $actor);
        }
    }

    /**
     * Fecha y motivo de la baja, fin del acceso, casa sin director y bitácora.
     */
    private function registrarBaja(Persona $persona, string $motivo, Usuario $actor): void
    {
        $motivo = trim($motivo);
        $persona->registroEstado()->forceFill(['fecha_baja' => now(), 'motivo_baja' => $motivo])->save();

        // Sin tokens de la API; la sesión web la cierra el middleware 'activo'.
        $persona->usuario()?->tokens()->delete();

        // La casa del director queda sin director.
        if ($persona->tipo === 'director') {
            CasaCultura::where('id_director', $persona->id())->update(['id_director' => null]);
        }

        $casa = $persona->nombreCasa() ? " ({$persona->nombreCasa()})" : '';
        $this->bitacora->registrar($actor, 'BAJA', $persona->entidad(),
            "Dio de baja al {$persona->etiqueta()} {$persona->nombre()}{$casa}. Motivo: {$motivo}", $persona->id());
    }

    /**
     * Anota la reactivación con la fecha y el motivo de la baja anterior, que
     * siguen guardados. Un director vuelve a ser el de su casa.
     */
    private function registrarReactivacion(Persona $persona, Usuario $actor): void
    {
        if ($persona->tipo === 'director') {
            CasaCultura::whereKey($persona->idCasa())->update(['id_director' => $persona->id()]);
        }

        $registro = $persona->registroEstado();
        $anterior = $registro->fecha_baja
            ? ' (dado de baja el '.$registro->fecha_baja->format('d/m/Y').($registro->motivo_baja ? "; motivo: {$registro->motivo_baja}" : '').')'
            : '';

        $this->bitacora->registrar($actor, 'ACTUALIZAR', $persona->entidad(),
            "Reactivó al {$persona->etiqueta()} {$persona->nombre()}{$anterior}.", $persona->id());
    }
}
