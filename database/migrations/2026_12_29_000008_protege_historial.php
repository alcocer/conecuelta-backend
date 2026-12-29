<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El historial sobrevive a la eliminación definitiva de una persona.
 *
 * - modificacion.id_usuario pasa a NULL permitido y su llave foránea de
 *   ON DELETE CASCADE a ON DELETE SET NULL (antes, borrar a alguien borraba
 *   todo lo que había hecho en la bitácora).
 * - Nombre guardado en el momento: modificacion.nombre_usuario,
 *   pago.nombre_recibio y constancia.nombre_firmante, llenados aquí desde usuario.
 *   pago.id_usuario_recibio y constancia.firmado_por ya eran ON DELETE SET NULL.
 *
 * Se puede correr varias veces: solo llena los nombres vacíos.
 */
return new class extends Migration
{
    /** tabla => [columna del usuario, columna del nombre guardado, columna anterior]. */
    private const NOMBRES = [
        'modificacion' => ['id_usuario', 'nombre_usuario', 'id_usuario'],
        'pago' => ['id_usuario_recibio', 'nombre_recibio', 'id_usuario_recibio'],
        'constancia' => ['firmado_por', 'nombre_firmante', 'firmado_por'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('modificacion')) {
            $this->modificacionSinCascada();
        }

        foreach (self::NOMBRES as $tabla => [$columnaUsuario, $columnaNombre, $despuesDe]) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            if (! Schema::hasColumn($tabla, $columnaNombre)) {
                Schema::table($tabla, fn (Blueprint $t) => $t->string($columnaNombre, 255)->nullable()->after($despuesDe)
                    ->comment('nombre de la persona guardado en el momento; se conserva si se elimina'));
            }
            if (Schema::hasTable('usuario')) {
                $this->llenarNombres($tabla, $columnaUsuario, $columnaNombre);
            }
        }
    }

    /**
     * Quita los nombres guardados. La llave de la bitácora vuelve a CASCADE
     * solo si no hay registros sin usuario.
     */
    public function down(): void
    {
        foreach (self::NOMBRES as $tabla => [, $columnaNombre]) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columnaNombre)) {
                Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn($columnaNombre));
            }
        }

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)
            && Schema::hasTable('modificacion')
            && DB::table('modificacion')->whereNull('id_usuario')->doesntExist()) {
            $this->cambiarLlaveModificacion('CASCADE', 'NOT NULL');
        }
    }

    /**
     * id_usuario NULL permitido y ON DELETE SET NULL.
     */
    private function modificacionSinCascada(): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $regla = DB::selectOne(
                'SELECT rc.DELETE_RULE AS regla FROM information_schema.REFERENTIAL_CONSTRAINTS rc
                 JOIN information_schema.KEY_COLUMN_USAGE k ON k.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA AND k.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
                 WHERE rc.CONSTRAINT_SCHEMA = DATABASE() AND k.TABLE_NAME = ? AND k.COLUMN_NAME = ?',
                ['modificacion', 'id_usuario']
            );
            if ($regla?->regla !== 'SET NULL') {
                $this->cambiarLlaveModificacion('SET NULL', 'NULL');
            }

            return;
        }

        // SQLite (pruebas): solo hace falta permitir NULL.
        Schema::table('modificacion', fn (Blueprint $t) => $t->unsignedInteger('id_usuario')->nullable()->change());
    }

    /**
     * Reemplaza la llave foránea de modificacion.id_usuario (MySQL).
     */
    private function cambiarLlaveModificacion(string $alBorrar, string $nulo): void
    {
        $llaves = DB::select(
            'SELECT CONSTRAINT_NAME AS nombre FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            ['modificacion', 'id_usuario']
        );
        foreach ($llaves as $llave) {
            DB::statement("ALTER TABLE modificacion DROP FOREIGN KEY `{$llave->nombre}`");
        }
        DB::statement("ALTER TABLE modificacion MODIFY id_usuario INT UNSIGNED {$nulo}");
        DB::statement("ALTER TABLE modificacion ADD CONSTRAINT fk_modificacion_usuario FOREIGN KEY (id_usuario)
            REFERENCES usuario(id_usuario) ON DELETE {$alBorrar} ON UPDATE CASCADE");
    }

    /**
     * Copia el nombre completo del usuario a los registros que no lo tienen.
     */
    private function llenarNombres(string $tabla, string $columnaUsuario, string $columnaNombre): void
    {
        $ids = DB::table($tabla)->whereNotNull($columnaUsuario)->whereNull($columnaNombre)->distinct()->pluck($columnaUsuario);

        foreach ($ids->chunk(200) as $grupo) {
            $usuarios = DB::table('usuario')->whereIn('id_usuario', $grupo)->get(['id_usuario', 'nombre', 'apellido_paterno', 'apellido_materno']);
            foreach ($usuarios as $u) {
                $materno = $u->apellido_materno === 'SIN APELLIDO' ? '' : $u->apellido_materno;
                $nombre = trim(preg_replace('/\s+/', ' ', "{$u->nombre} {$u->apellido_paterno} {$materno}"));
                DB::table($tabla)->where($columnaUsuario, $u->id_usuario)->whereNull($columnaNombre)->update([$columnaNombre => $nombre]);
            }
        }
    }
};
