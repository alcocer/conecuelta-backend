<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - curso.carta_compromiso: la carta compromiso pasa del maestro al curso
 *   (una por curso; ruta del archivo en el disco privado). Las columnas
 *   maestro.carta_compromiso_1 y _2 se conservan, con sus archivos, solo
 *   para consulta.
 * - alumno.grupo_indigena_otro: lo que se especifica cuando el grupo
 *   indígena es "Otro".
 *
 * No borra ni cambia datos existentes y se puede correr varias veces.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('curso') && ! Schema::hasColumn('curso', 'carta_compromiso')) {
            Schema::table('curso', function (Blueprint $t) {
                $columna = $t->string('carta_compromiso', 255)->nullable()->comment('ruta del archivo en el disco privado');
                if (Schema::hasColumn('curso', 'estado')) {
                    $columna->after('estado');
                }
            });
        }

        if (Schema::hasTable('alumno') && ! Schema::hasColumn('alumno', 'grupo_indigena_otro')) {
            Schema::table('alumno', function (Blueprint $t) {
                $columna = $t->string('grupo_indigena_otro', 100)->nullable()->comment('lo especificado cuando grupo_indigena es OTRO');
                if (Schema::hasColumn('alumno', 'grupo_indigena')) {
                    $columna->after('grupo_indigena');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('curso') && Schema::hasColumn('curso', 'carta_compromiso')) {
            Schema::table('curso', fn (Blueprint $t) => $t->dropColumn('carta_compromiso'));
        }

        if (Schema::hasTable('alumno') && Schema::hasColumn('alumno', 'grupo_indigena_otro')) {
            Schema::table('alumno', fn (Blueprint $t) => $t->dropColumn('grupo_indigena_otro'));
        }
    }
};
