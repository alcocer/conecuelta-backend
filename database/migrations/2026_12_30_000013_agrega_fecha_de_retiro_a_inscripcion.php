<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fecha en que el alumno se retiró del curso (inscripcion.fecha_retiro), para
 * el aviso "Este alumno se retiró de este curso el [fecha]" al intentar
 * inscribirlo otra vez. Se llena al pasar la inscripción a RETIRADA y se
 * vacía al reactivarla. Las inscripciones que ya estaban retiradas quedan
 * sin fecha (no se sabe cuándo se retiraron); su aviso sale sin fecha.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inscripcion') || Schema::hasColumn('inscripcion', 'fecha_retiro')) {
            return;
        }

        Schema::table('inscripcion', function (Blueprint $table) {
            $table->date('fecha_retiro')->nullable()->after('estado')
                ->comment('cuándo pasó a RETIRADA; vacía si nunca se retiró o se reactivó');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('inscripcion') && Schema::hasColumn('inscripcion', 'fecha_retiro')) {
            Schema::table('inscripcion', function (Blueprint $table) {
                $table->dropColumn('fecha_retiro');
            });
        }
    }
};
