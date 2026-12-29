<?php

namespace App\Services;

use App\Models\Asistencia;
use App\Models\Constancia;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Modificacion;
use App\Models\Pago;
use App\Models\Usuario;
use App\Support\Persona;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Eliminación definitiva de una persona: solo el administrador general, y
 * solo de alguien que ya está dado de baja.
 *
 * Se borran sus datos personales (usuario, su tabla de rol y sus permisos
 * por área), sus archivos (documentos y fotos) y, si es alumno, sus
 * inscripciones, asistencias, reconocimientos y pagos. Se conserva lo que
 * hizo en el sistema: la bitácora, los pagos que registró y los
 * reconocimientos que firmó para otros, con el nombre guardado en el momento.
 */
class EliminacionDefinitivaService
{
    public const MENSAJE_SOLO_GENERAL = 'Solo el administrador general puede eliminar definitivamente a una persona.';

    public const MENSAJE_ACTIVA = 'Primero da de baja a esta persona.';

    public const MENSAJE_A_SI_MISMO = 'No puede eliminarse a sí mismo.';

    public const MENSAJE_CONFIRMACION = 'El texto de confirmación no coincide.';

    public function __construct(
        private PermisoAreaService $permisos,
        private RegistroModificacionService $bitacora,
    ) {}

    public function puedeEliminar(Usuario $actor): bool
    {
        return $this->permisos->esGeneral($actor);
    }

    /**
     * Motivo por el que no se puede eliminar a la persona, con lo que hay que
     * hacer primero; null si se puede.
     */
    public function motivoParaNoEliminar(Persona $persona, Usuario $actor): ?string
    {
        if (! $this->puedeEliminar($actor)) {
            return self::MENSAJE_SOLO_GENERAL;
        }

        if ($persona->usuario()?->id_usuario === $actor->id_usuario) {
            return self::MENSAJE_A_SI_MISMO;
        }

        if ($persona->tipo === 'administrador' && $persona->modelo->es_general) {
            return AdministradorActivoService::MENSAJE_GENERAL;
        }

        if ($persona->estaActiva()) {
            return self::MENSAJE_ACTIVA;
        }

        if ($persona->tipo === 'maestro') {
            $cursos = Curso::where('id_maestro', $persona->id())->count();
            if ($cursos > 0) {
                return "Este maestro tiene {$cursos} curso(s) asignado(s). Reasigna sus cursos a otro maestro y vuelve a intentarlo.";
            }
        }

        if ($persona->tipo === 'tutor') {
            $alumnos = $persona->modelo->alumnos()->count();
            if ($alumnos > 0) {
                return "Este tutor tiene {$alumnos} alumno(s). Reasigna o elimina primero a sus alumnos.";
            }
        }

        return null;
    }

    /**
     * Lo que se va a borrar y lo que se conserva, para la pantalla de
     * confirmación y la bitácora.
     *
     * @return array{borrar: list<string>, conservar: list<string>, cantidades: array<string, int|float>}
     */
    public function resumen(Persona $persona): array
    {
        $borrar = ['Datos personales y de acceso del '.$persona->etiqueta()];
        if ($persona->tipo === 'administrador') {
            $borrar[] = 'Permisos por área';
        }

        $archivos = count($this->archivos($persona));
        $borrar[] = $archivos > 0 ? "Documentos y fotografías: {$archivos} archivo(s)" : 'Documentos y fotografías: no tiene archivos cargados';

        $cantidades = [];
        if ($persona->tipo === 'alumno') {
            $ids = Inscripcion::where('id_alumno', $persona->id())->pluck('id_inscripcion');
            $cantidades = [
                'inscripciones' => $ids->count(),
                'asistencias' => Asistencia::whereIn('id_inscripcion', $ids)->count(),
                'reconocimientos' => Constancia::whereIn('id_inscripcion', $ids)->count(),
                'pagos' => Pago::whereIn('id_inscripcion', $ids)->count(),
                'total_pagos' => (float) Pago::whereIn('id_inscripcion', $ids)->sum('monto'),
            ];
            $borrar[] = "Inscripciones: {$cantidades['inscripciones']}";
            $borrar[] = "Asistencias: {$cantidades['asistencias']}";
            $borrar[] = "Reconocimientos: {$cantidades['reconocimientos']}";
            $borrar[] = "Pagos: {$cantidades['pagos']} por ".self::pesos($cantidades['total_pagos']);
        }

        $conservar = [];
        if ($usuario = $persona->usuario()) {
            $conservar = [
                'Cambios que realizó en el sistema: '.Modificacion::where('id_usuario', $usuario->id_usuario)->count(),
                'Pagos que registró para otros alumnos: '.Pago::where('id_usuario_recibio', $usuario->id_usuario)
                    ->when($persona->tipo === 'alumno', fn ($q) => $q->whereNotIn('id_inscripcion', Inscripcion::where('id_alumno', $persona->id())->select('id_inscripcion')))
                    ->count(),
                'Reconocimientos que firmó: '.Constancia::where('firmado_por', $usuario->id_usuario)->count(),
            ];
        }
        $conservar[] = 'El historial de cambios de la bitácora, con su nombre guardado';

        return ['borrar' => $borrar, 'conservar' => $conservar, 'cantidades' => $cantidades];
    }

    /**
     * Borra a la persona en una sola transacción (si algo falla no se borra
     * nada) y después sus archivos. Devuelve el motivo por el que no se pudo,
     * o null si se eliminó.
     */
    public function eliminar(Persona $persona, string $motivo, Usuario $actor): ?string
    {
        $archivos = $this->archivos($persona);

        $impedimento = DB::transaction(function () use ($persona, $motivo, $actor) {
            $impedimento = $this->motivoParaNoEliminar($persona, $actor);
            if ($impedimento !== null) {
                return $impedimento;
            }

            $resumen = $this->resumen($persona);
            $descripcion = $this->descripcion($persona, trim($motivo), $resumen['cantidades']);

            if ($persona->tipo === 'alumno') {
                $ids = Inscripcion::where('id_alumno', $persona->id())->pluck('id_inscripcion');
                Constancia::whereIn('id_inscripcion', $ids)->delete();
                Pago::whereIn('id_inscripcion', $ids)->delete();
                Asistencia::whereIn('id_inscripcion', $ids)->delete();
                Inscripcion::whereIn('id_inscripcion', $ids)->delete();
            }

            if ($usuario = $persona->usuario()) {
                $usuario->tokens()->delete();
                if ($persona->tipo === 'administrador') {
                    DB::table('administrador_permiso')->where('id_administrador', $persona->id())->delete();
                }
                if ($persona->tipo === 'director') {
                    DB::table('casa_cultura')->where('id_director', $persona->id())->update(['id_director' => null]);
                }
                // Primero la fila del rol y luego el usuario (en MySQL el
                // ON DELETE CASCADE lo haría solo).
                $persona->modelo->delete();
                $usuario->delete();
            } else {
                $persona->modelo->delete();
            }

            $this->bitacora->registrar($actor, 'ELIMINAR', $persona->entidad(), $descripcion, $persona->id());

            return null;
        });

        if ($impedimento === null) {
            Storage::disk('local')->delete($archivos);
        }

        return $impedimento;
    }

    /**
     * Archivos de la persona en el disco privado: documentos y foto del
     * maestro, foto del alumno, del tutor o de su usuario.
     *
     * @return list<string>
     */
    public function archivos(Persona $persona): array
    {
        $campos = match ($persona->tipo) {
            'maestro' => [...DocumentoMaestroService::camposDescargables(), 'foto'],
            'alumno', 'tutor' => ['foto'],
            default => [],
        };

        $rutas = array_map(fn ($campo) => $persona->modelo->{$campo}, $campos);
        $rutas[] = $persona->usuario()?->foto;

        return array_values(array_unique(array_filter($rutas, fn ($ruta) => filled($ruta) && Storage::disk('local')->exists($ruta))));
    }

    /**
     * Descripción para la bitácora: rol, nombre, casa, motivo y cantidades;
     * sin datos sensibles (CURP, dirección, salud ni grupo indígena).
     */
    private function descripcion(Persona $persona, string $motivo, array $cantidades): string
    {
        $casa = $persona->nombreCasa() ? " de la casa de cultura {$persona->nombreCasa()}" : '';
        $texto = "Eliminó definitivamente al {$persona->etiqueta()} {$persona->nombre()}{$casa}. Motivo: {$motivo}";

        if ($cantidades !== []) {
            $texto .= ". Se borraron {$cantidades['inscripciones']} inscripción(es), {$cantidades['asistencias']} asistencia(s), "
                ."{$cantidades['reconocimientos']} reconocimiento(s) y {$cantidades['pagos']} pago(s) por ".self::pesos($cantidades['total_pagos']);
        }

        return $texto.'.';
    }

    /** "$1,500.00" */
    public static function pesos(float $monto): string
    {
        return '$'.number_format($monto, 2);
    }
}
