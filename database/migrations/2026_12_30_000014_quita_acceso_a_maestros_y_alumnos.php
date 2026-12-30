<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Maestros y alumnos pasan a ser solo registros: se capturan en el sistema,
 * pero nunca inician sesión (solo entran administradores y directores).
 *
 * - usuario.usuario_login y usuario.contrasena aceptan NULL. Se conserva el
 *   UNIQUE de usuario_login (varios NULL no chocan).
 * - A todos los MAESTRO y ALUMNO se les quitan el usuario y la contraseña.
 * - Se borran los tokens de Sanctum y, si las sesiones se guardan en la base
 *   (tabla sessions), las sesiones abiertas de maestros y alumnos. Con
 *   sesiones en archivos, el middleware 'activo' cierra cualquiera que quede.
 *
 * No borra a nadie ni toca sus datos, cursos, inscripciones, asistencias ni
 * su historial. down() solo vuelve a exigir las columnas si ya no queda
 * ningún NULL (las credenciales borradas no se pueden recuperar).
 */
return new class extends Migration
{
    private const ROLES_SIN_ACCESO = ['MAESTRO', 'ALUMNO'];

    public function up(): void
    {
        if (! Schema::hasTable('usuario')) {
            return;
        }

        $esMysql = DB::getDriverName() === 'mysql';

        if ($esMysql) {
            DB::statement("ALTER TABLE usuario
                MODIFY usuario_login VARCHAR(50) NULL COMMENT 'solo administradores y directores; NULL en maestros y alumnos (no inician sesión)',
                MODIFY contrasena VARCHAR(255) NULL COMMENT 'cifrada; NULL en maestros y alumnos'");
        }

        $ids = DB::table('usuario')->whereIn('rol', self::ROLES_SIN_ACCESO)->pluck('id_usuario');

        $conCredenciales = DB::table('usuario')
            ->whereIn('rol', self::ROLES_SIN_ACCESO)
            ->where(fn ($q) => $q->whereNotNull('usuario_login')->orWhereNotNull('contrasena'))
            ->selectRaw('rol, COUNT(*) AS total')
            ->groupBy('rol')
            ->pluck('total', 'rol');

        DB::table('usuario')
            ->whereIn('rol', self::ROLES_SIN_ACCESO)
            ->update(['usuario_login' => null, 'contrasena' => null]);

        $tokens = 0;
        if (Schema::hasTable('personal_access_tokens') && $ids->isNotEmpty()) {
            $tokens = DB::table('personal_access_tokens')
                ->where('tokenable_type', 'App\\Models\\Usuario')
                ->whereIn('tokenable_id', $ids)
                ->delete();
        }

        $sesiones = 0;
        if (Schema::hasTable('sessions') && $ids->isNotEmpty()) {
            $sesiones = DB::table('sessions')->whereIn('user_id', $ids)->delete();
        }

        $this->reportar(sprintf(
            'Acceso de maestros y alumnos: se quitaron usuario y contraseña a %d maestro(s) y %d alumno(s); se borraron %d token(s) y %d sesión(es).',
            $conCredenciales['MAESTRO'] ?? 0,
            $conCredenciales['ALUMNO'] ?? 0,
            $tokens,
            $sesiones,
        ));
    }

    public function down(): void
    {
        if (! Schema::hasTable('usuario') || DB::getDriverName() !== 'mysql') {
            return;
        }

        $nulos = DB::table('usuario')
            ->where(fn ($q) => $q->whereNull('usuario_login')->orWhereNull('contrasena'))
            ->count();

        if ($nulos > 0) {
            $this->reportar("No se vuelven a exigir usuario y contraseña: {$nulos} usuario(s) no los tienen (maestros y alumnos).");

            return;
        }

        DB::statement('ALTER TABLE usuario
            MODIFY usuario_login VARCHAR(50) NOT NULL,
            MODIFY contrasena VARCHAR(255) NOT NULL');
    }

    /**
     * Deja el aviso en el log y, si se corre desde la consola, también en pantalla.
     */
    private function reportar(string $mensaje): void
    {
        Log::warning($mensaje);

        if (app()->runningInConsole()) {
            echo $mensaje.PHP_EOL;
        }
    }
};
