<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5: agrega inscripcion.costo_acordado (DECIMAL 10,2), lo que el alumno
 * debe pagar en una sola exhibición. Con PAGO_COMPLETO es el costo del curso;
 * con BECADO o DESCUENTO puede ser menor (mínimo 0).
 *
 * Las inscripciones que ya existen toman el costo de su curso, tal como se
 * pidió; las que tengan pagos que no coinciden con ese costo se revisan a mano
 * (no se borra ningún pago). direccion_actual se queda en la base, opcional,
 * aunque el formulario ya no la pide.
 *
 * Se puede correr varias veces: la columna solo se agrega una vez y el costo
 * solo se copia en la corrida que la crea.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inscripcion') || Schema::hasColumn('inscripcion', 'costo_acordado')) {
            return;
        }

        Schema::table('inscripcion', function (Blueprint $t) {
            $t->decimal('costo_acordado', 10, 2)->default(0)->after('monto_pagado');
        });

        if (Schema::hasTable('curso')) {
            DB::table('inscripcion')->update([
                'costo_acordado' => DB::raw('(SELECT curso.costo_inscripcion FROM curso WHERE curso.id_curso = inscripcion.id_curso)'),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('inscripcion') && Schema::hasColumn('inscripcion', 'costo_acordado')) {
            Schema::table('inscripcion', fn (Blueprint $t) => $t->dropColumn('costo_acordado'));
        }
    }
};
