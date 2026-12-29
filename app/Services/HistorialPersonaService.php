<?php

namespace App\Services;

use App\Models\Constancia;
use App\Models\Inscripcion;
use App\Models\Modificacion;
use App\Models\Pago;
use App\Models\Usuario;
use App\Support\Persona;
use Illuminate\Database\Eloquent\Builder;

/**
 * Historial de una persona, igual si está activa o dada de baja.
 *
 * - Administrador, director y maestro: los cambios que realizó (bitácora),
 *   los pagos que registró y los reconocimientos que expidió.
 * - Alumno: los cambios hechos sobre su registro, sus inscripciones, sus
 *   pagos y sus reconocimientos.
 * - Tutor: los cambios hechos sobre su registro.
 *
 * Cada lista va de la más reciente a la más antigua, con filtro de fechas.
 *
 * Lo ven el administrador general, los administradores con el área
 * "Historial de cambios" y el director, solo para maestros, tutores y
 * alumnos de su casa.
 */
class HistorialPersonaService
{
    /** Registros por página en la ficha. */
    public const POR_PAGINA = 10;

    /** Tope de registros por lista en el PDF. */
    public const TOPE_PDF = 1000;

    public function __construct(
        private AccesoService $acceso,
        private PermisoAreaService $permisos,
    ) {}

    /**
     * ¿$actor puede ver el historial de la persona?
     */
    public function puedeVer(Usuario $actor, Persona $persona): bool
    {
        if ($actor->rol === 'ADMINISTRADOR') {
            return $this->permisos->esGeneral($actor) || $this->permisos->tieneArea($actor, 'modificaciones');
        }

        return $this->acceso->esDirector($actor)
            && in_array($persona->tipo, ['maestro', 'tutor', 'alumno'], true)
            && $persona->idCasa() !== null
            && (int) $this->acceso->casaDelDirector($actor) === $persona->idCasa();
    }

    /**
     * Las listas del historial de la persona. Con $paginar, cada lista es una
     * página (parámetro "pagina_<clave>"); si no, trae todo (para el PDF).
     *
     * @return array<string, array{titulo: string, tipo: string, registros: mixed, total: float|null}>
     */
    public function secciones(Persona $persona, ?string $desde, ?string $hasta, bool $paginar = true): array
    {
        $idUsuario = $persona->usuario()?->id_usuario;

        $listas = match ($persona->tipo) {
            'alumno' => [
                'cambios' => ['Cambios en su registro', 'cambios', $this->cambiosSobre($persona), 'fecha_hora'],
                'inscripciones' => ['Inscripciones', 'inscripciones', Inscripcion::with('curso.casaCultura')
                    ->where('id_alumno', $persona->id())->orderByDesc('fecha_inscripcion')->orderByDesc('id_inscripcion'), 'fecha_inscripcion'],
                'pagos' => ['Pagos', 'pagos', Pago::with(['inscripcion.curso', 'inscripcion.alumno.usuario', 'usuarioRecibio'])
                    ->whereHas('inscripcion', fn ($q) => $q->where('id_alumno', $persona->id()))
                    ->orderByDesc('fecha_pago')->orderByDesc('id_pago'), 'fecha_pago'],
                'reconocimientos' => ['Reconocimientos', 'reconocimientos', Constancia::with(['inscripcion.curso', 'inscripcion.alumno.usuario', 'firmante'])
                    ->whereHas('inscripcion', fn ($q) => $q->where('id_alumno', $persona->id()))
                    ->orderByDesc('fecha_emision')->orderByDesc('id_constancia'), 'fecha_emision'],
            ],
            'tutor' => [
                'cambios' => ['Cambios en su registro', 'cambios', $this->cambiosSobre($persona), 'fecha_hora'],
            ],
            default => [
                'cambios' => ['Cambios que realizó', 'cambios', Modificacion::with('usuario')
                    ->where('id_usuario', $idUsuario)->orderByDesc('fecha_hora')->orderByDesc('id_modificacion'), 'fecha_hora'],
                'pagos' => ['Pagos que registró', 'pagos', Pago::with(['inscripcion.curso', 'inscripcion.alumno.usuario', 'usuarioRecibio'])
                    ->where('id_usuario_recibio', $idUsuario)->orderByDesc('fecha_pago')->orderByDesc('id_pago'), 'fecha_pago'],
                'reconocimientos' => ['Reconocimientos que expidió', 'reconocimientos', Constancia::with(['inscripcion.curso', 'inscripcion.alumno.usuario', 'firmante'])
                    ->where('firmado_por', $idUsuario)->orderByDesc('fecha_emision')->orderByDesc('id_constancia'), 'fecha_emision'],
            ],
        };

        $secciones = [];
        foreach ($listas as $clave => [$titulo, $tipo, $consulta, $columnaFecha]) {
            $this->filtrarFechas($consulta, $columnaFecha, $desde, $hasta);
            $total = $tipo === 'pagos' ? (float) (clone $consulta)->reorder()->sum('monto') : null;

            $secciones[$clave] = [
                'titulo' => $titulo,
                'tipo' => $tipo,
                'registros' => $paginar
                    ? $consulta->paginate(self::POR_PAGINA, ['*'], "pagina_{$clave}")->withQueryString()->fragment('historial')
                    : $consulta->limit(self::TOPE_PDF)->get(),
                'total' => $total,
            ];
        }

        return $secciones;
    }

    /**
     * Cambios de la bitácora hechos sobre el registro de la persona (alta,
     * ediciones, baja y reactivación).
     */
    private function cambiosSobre(Persona $persona): Builder
    {
        return Modificacion::with('usuario')
            ->where('entidad', $persona->entidad())
            ->where('id_registro', $persona->id())
            ->orderByDesc('fecha_hora')->orderByDesc('id_modificacion');
    }

    /**
     * Fecha del filtro (AAAA-MM-DD) o null si viene vacía o no es válida.
     */
    public static function fecha(mixed $valor): ?string
    {
        if (! is_string($valor) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $partes)) {
            return null;
        }

        return checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1]) ? $valor : null;
    }

    private function filtrarFechas(Builder $consulta, string $columna, ?string $desde, ?string $hasta): void
    {
        $consulta->when($desde, fn ($q) => $q->whereDate($columna, '>=', $desde))
            ->when($hasta, fn ($q) => $q->whereDate($columna, '<=', $hasta));
    }
}
