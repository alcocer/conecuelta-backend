<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 (aislamiento entre casas): agrega id_casa_cultura a tutor y alumno
 * y lo llena con lo que se puede deducir de los datos existentes:
 * - alumno: la casa del curso de su inscripción más reciente.
 * - tutor: la casa de sus alumnos, solo si todos están en la misma casa.
 * Lo que no se puede deducir queda en NULL para revisarlo a mano (nunca se
 * asigna una casa al azar).
 *
 * Es idempotente: si las tablas no existen (pruebas en SQLite, que crean su
 * propio esquema) no hace nada, y si la columna ya existe (instalación nueva
 * desde database/sql/conecuelta_db.sql) no la vuelve a crear.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('alumno') || ! Schema::hasTable('tutor')) {
            return;
        }

        if (! Schema::hasColumn('tutor', 'id_casa_cultura')) {
            Schema::table('tutor', function (Blueprint $table) {
                $table->unsignedInteger('id_casa_cultura')->nullable()->after('foto');
                $table->foreign('id_casa_cultura', 'fk_tutor_casa')
                    ->references('id_casa_cultura')->on('casa_cultura')
                    ->restrictOnDelete()->cascadeOnUpdate();
            });
        }

        if (! Schema::hasColumn('alumno', 'id_casa_cultura')) {
            Schema::table('alumno', function (Blueprint $table) {
                $table->unsignedInteger('id_casa_cultura')->nullable()->after('tipo_tutor');
                $table->foreign('id_casa_cultura', 'fk_alumno_casa')
                    ->references('id_casa_cultura')->on('casa_cultura')
                    ->restrictOnDelete()->cascadeOnUpdate();
            });
        }

        // Alumnos: casa del curso de su inscripción más reciente (por fecha y, si
        // empatan, por id). Los que no tienen inscripciones quedan en NULL.
        DB::statement('
            UPDATE alumno SET id_casa_cultura = (
                SELECT c.id_casa_cultura
                FROM inscripcion i
                JOIN curso c ON c.id_curso = i.id_curso
                WHERE i.id_alumno = alumno.id_alumno
                ORDER BY i.fecha_inscripcion DESC, i.id_inscripcion DESC
                LIMIT 1
            )
            WHERE id_casa_cultura IS NULL
        ');

        // Tutores: la casa de sus alumnos, solo si todos sus alumnos (con casa ya
        // asignada) están en una sola casa. Si están en varias o no tiene alumnos,
        // queda en NULL.
        DB::statement('
            UPDATE tutor SET id_casa_cultura = (
                SELECT MIN(a.id_casa_cultura)
                FROM alumno a
                WHERE a.id_tutor = tutor.id_tutor AND a.id_casa_cultura IS NOT NULL
            )
            WHERE id_casa_cultura IS NULL
              AND (
                SELECT COUNT(DISTINCT a.id_casa_cultura)
                FROM alumno a
                WHERE a.id_tutor = tutor.id_tutor AND a.id_casa_cultura IS NOT NULL
              ) = 1
        ');
    }

    public function down(): void
    {
        if (Schema::hasTable('alumno') && Schema::hasColumn('alumno', 'id_casa_cultura')) {
            Schema::table('alumno', function (Blueprint $table) {
                $table->dropForeign('fk_alumno_casa');
                $table->dropColumn('id_casa_cultura');
            });
        }

        if (Schema::hasTable('tutor') && Schema::hasColumn('tutor', 'id_casa_cultura')) {
            Schema::table('tutor', function (Blueprint $table) {
                $table->dropForeign('fk_tutor_casa');
                $table->dropColumn('id_casa_cultura');
            });
        }
    }
};
