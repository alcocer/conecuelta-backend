<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bajas en lugar de borrado: las personas se dan de baja (estado INACTIVO)
 * y se conserva su historial.
 *
 * - usuario y tutor: fecha_baja y motivo_baja (la última baja; las anteriores
 *   quedan en la bitácora).
 * - tutor: estado ACTIVO/INACTIVO (todos los existentes quedan ACTIVO).
 * - modificacion: acción BAJA, descripción de hasta 1000 caracteres (para el
 *   motivo) e id_registro, el id del registro afectado, para armar el historial
 *   propio de cada persona.
 *
 * No borra ni cambia datos existentes y se puede correr varias veces.
 */
return new class extends Migration
{
    public function up(): void
    {
        $esMysql = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

        if (Schema::hasTable('usuario')) {
            $this->agregarBaja('usuario', 'estado');
        }

        if (Schema::hasTable('tutor')) {
            if (! Schema::hasColumn('tutor', 'estado')) {
                Schema::table('tutor', function (Blueprint $t) use ($esMysql) {
                    $columna = $esMysql
                        ? $t->enum('estado', ['ACTIVO', 'INACTIVO'])->default('ACTIVO')
                        : $t->string('estado', 10)->default('ACTIVO');
                    if (Schema::hasColumn('tutor', 'id_casa_cultura')) {
                        $columna->after('id_casa_cultura');
                    }
                });
            }
            $this->agregarBaja('tutor', 'estado');
        }

        if (Schema::hasTable('modificacion')) {
            if ($esMysql) {
                DB::statement("ALTER TABLE modificacion MODIFY accion ENUM('CREAR','ACTUALIZAR','ELIMINAR','BAJA') NOT NULL");
                DB::statement('ALTER TABLE modificacion MODIFY descripcion VARCHAR(1000) NOT NULL');
            }
            if (! Schema::hasColumn('modificacion', 'id_registro')) {
                Schema::table('modificacion', function (Blueprint $t) {
                    $t->unsignedInteger('id_registro')->nullable()->after('entidad')
                        ->comment('id del registro afectado (persona, curso...); NULL en registros viejos');
                    $t->index(['entidad', 'id_registro'], 'ix_modificacion_registro');
                });
            }
        }
    }

    /**
     * Quita las columnas nuevas. La acción BAJA vuelve a guardarse como
     * ACTUALIZAR para no perder esos registros de la bitácora.
     */
    public function down(): void
    {
        $esMysql = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

        if (Schema::hasTable('modificacion')) {
            if (Schema::hasColumn('modificacion', 'id_registro')) {
                Schema::table('modificacion', function (Blueprint $t) {
                    $t->dropIndex('ix_modificacion_registro');
                    $t->dropColumn('id_registro');
                });
            }
            DB::table('modificacion')->where('accion', 'BAJA')->update(['accion' => 'ACTUALIZAR']);
            if ($esMysql) {
                DB::statement("ALTER TABLE modificacion MODIFY accion ENUM('CREAR','ACTUALIZAR','ELIMINAR') NOT NULL");
            }
        }

        foreach (['usuario' => ['fecha_baja', 'motivo_baja'], 'tutor' => ['fecha_baja', 'motivo_baja', 'estado']] as $tabla => $columnas) {
            foreach ($columnas as $columna) {
                if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna)) {
                    Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn($columna));
                }
            }
        }
    }

    /**
     * Agrega fecha_baja y motivo_baja después de la columna indicada.
     */
    private function agregarBaja(string $tabla, string $despuesDe): void
    {
        if (! Schema::hasColumn($tabla, 'fecha_baja')) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dateTime('fecha_baja')->nullable()->after($despuesDe));
        }
        if (! Schema::hasColumn($tabla, 'motivo_baja')) {
            Schema::table($tabla, fn (Blueprint $t) => $t->string('motivo_baja', 500)->nullable()->after('fecha_baja'));
        }
    }
};
