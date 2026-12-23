<?php

use App\Services\PermisoAreaService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4: datos de administradores y directores, administrador general y
 * permisos por área.
 *
 * - administrador y director: numero_empleado (único dentro de su tabla) y
 *   area. En la base quedan opcionales para no romper los registros que ya
 *   existen; el sistema los exige al crear y al editar.
 * - administrador.es_general (falso por defecto): se marca verdadero solo para
 *   el administrador cuyo usuario_login es "admin".
 * - Tabla administrador_permiso (id_administrador, area). Los administradores
 *   que ya existen quedan con todas las áreas, para no quitarles acceso.
 *
 * Se puede correr varias veces: solo agrega lo que falta y no duplica permisos.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['administrador' => 'id_administrador', 'director' => 'id_director'] as $tabla => $llave) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            if (! Schema::hasColumn($tabla, 'numero_empleado')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->string('numero_empleado', 30)->nullable()->unique("uq_{$tabla}_numero_empleado"));
            }
            if (! Schema::hasColumn($tabla, 'area')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->string('area', 150)->nullable());
            }
        }

        if (! Schema::hasTable('administrador')) {
            return;
        }

        if (! Schema::hasColumn('administrador', 'es_general')) {
            Schema::table('administrador', fn (Blueprint $t) => $t->boolean('es_general')->default(false));
        }

        $idGeneral = DB::table('usuario')
            ->where('rol', 'ADMINISTRADOR')
            ->whereRaw('LOWER(usuario_login) = ?', ['admin'])
            ->value('id_usuario');
        if ($idGeneral !== null) {
            DB::table('administrador')->where('id_administrador', $idGeneral)->update(['es_general' => true]);
        }

        if (! Schema::hasTable('administrador_permiso')) {
            Schema::create('administrador_permiso', function (Blueprint $t) {
                $t->charset = 'utf8mb4';
                $t->collation = 'utf8mb4_spanish_ci';
                $t->unsignedInteger('id_administrador');
                $t->string('area', 50);
                $t->primary(['id_administrador', 'area']);
                $t->foreign('id_administrador', 'fk_permiso_administrador')
                    ->references('id_administrador')->on('administrador')
                    ->cascadeOnDelete()->cascadeOnUpdate();
            });
        }

        // Los administradores que ya existen conservan acceso a todas las áreas.
        foreach (DB::table('administrador')->pluck('id_administrador') as $idAdministrador) {
            foreach (array_keys(PermisoAreaService::AREAS) as $area) {
                DB::table('administrador_permiso')->insertOrIgnore(['id_administrador' => $idAdministrador, 'area' => $area]);
            }
        }
    }

    /**
     * Quita la tabla de permisos y las columnas nuevas.
     */
    public function down(): void
    {
        Schema::dropIfExists('administrador_permiso');

        if (Schema::hasTable('administrador') && Schema::hasColumn('administrador', 'es_general')) {
            Schema::table('administrador', fn (Blueprint $t) => $t->dropColumn('es_general'));
        }

        foreach (['administrador', 'director'] as $tabla) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            if (Schema::hasColumn($tabla, 'numero_empleado')) {
                Schema::table($tabla, function (Blueprint $t) use ($tabla) {
                    $t->dropUnique("uq_{$tabla}_numero_empleado");
                    $t->dropColumn('numero_empleado');
                });
            }
            if (Schema::hasColumn($tabla, 'area')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn('area'));
            }
        }
    }
};
