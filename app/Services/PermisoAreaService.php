<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * Permisos por área de los administradores (Fase 4).
 *
 * - El administrador general (administrador.es_general) tiene todas las áreas y
 *   es el único que gestiona la sección Administradores.
 * - Los demás administradores solo usan las áreas marcadas en
 *   administrador_permiso. En las secciones que gestiona el director (maestros,
 *   cursos, tutores, alumnos, inscripciones, pagos, asistencia y
 *   reconocimientos) el administrador solo consulta.
 * - Los otros roles no se restringen aquí (los limita el middleware 'role').
 */
class PermisoAreaService
{
    /** Áreas del sistema: clave (la que usa el middleware 'area:<clave>') => nombre. */
    public const AREAS = [
        'casas' => 'Casas de cultura',
        'directores' => 'Directores',
        'maestros' => 'Maestros',
        'cursos' => 'Cursos',
        'tutores' => 'Tutores',
        'alumnos' => 'Alumnos',
        'inscripciones' => 'Inscripciones',
        'pagos' => 'Pagos',
        'asistencia' => 'Asistencia',
        'constancias' => 'Reconocimientos',
        'estadisticas' => 'Estadísticas',
        'modificaciones' => 'Historial de cambios',
    ];

    public const MENSAJE_SOLO_GENERAL = 'Solo el administrador general puede gestionar administradores.';

    /** Áreas ya consultadas por esta instancia, por id de administrador. */
    private array $cache = [];

    /** Resultado de esGeneral() ya consultado por esta instancia, por id. */
    private array $generales = [];

    /**
     * Mensaje del 403 cuando falta el área.
     */
    public static function mensajeSinArea(string $area): string
    {
        return 'No tiene permiso para el área «'.(self::AREAS[$area] ?? $area).'».';
    }

    /**
     * Indica si el usuario es el administrador general.
     */
    public function esGeneral(Usuario $usuario): bool
    {
        if ($usuario->rol !== 'ADMINISTRADOR') {
            return false;
        }

        return $this->generales[$usuario->id_usuario] ??= (bool) DB::table('administrador')
            ->where('id_administrador', $usuario->id_usuario)
            ->value('es_general');
    }

    /**
     * Indica si el usuario puede usar el área. Solo restringe a los
     * administradores que no son el general.
     */
    public function tieneArea(Usuario $usuario, string $area): bool
    {
        if ($usuario->rol !== 'ADMINISTRADOR' || $this->esGeneral($usuario)) {
            return true;
        }

        return in_array($area, $this->areasDe($usuario->id_usuario), true);
    }

    /**
     * Claves de las áreas marcadas para un administrador.
     */
    public function areasDe(int $idAdministrador): array
    {
        return $this->cache[$idAdministrador] ??= DB::table('administrador_permiso')
            ->where('id_administrador', $idAdministrador)
            ->pluck('area')
            ->all();
    }

    /**
     * Reemplaza las áreas de un administrador por las indicadas (las claves
     * desconocidas se ignoran). Llamar dentro de una transacción.
     */
    public function guardarAreas(int $idAdministrador, array $areas): void
    {
        $areas = array_values(array_intersect(array_keys(self::AREAS), $areas));

        DB::table('administrador_permiso')->where('id_administrador', $idAdministrador)->delete();
        DB::table('administrador_permiso')->insert(array_map(
            fn ($area) => ['id_administrador' => $idAdministrador, 'area' => $area],
            $areas,
        ));

        unset($this->cache[$idAdministrador]);
    }

    /**
     * Reglas de validación del checklist de áreas.
     */
    public function reglas(): array
    {
        return [
            'areas' => 'nullable|array',
            'areas.*' => 'string|in:'.implode(',', array_keys(self::AREAS)),
        ];
    }
}
