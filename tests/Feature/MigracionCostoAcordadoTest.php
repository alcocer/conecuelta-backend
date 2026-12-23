<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fase 5: la migración 2026_12_23_000005 agrega inscripcion.costo_acordado y
 * copia en las inscripciones existentes el costo de su curso, sin tocar los
 * pagos ni la dirección actual (se puede correr dos veces).
 */
class MigracionCostoAcordadoTest extends TestCase
{
    use RefreshDatabase;

    public function test_las_inscripciones_existentes_toman_el_costo_de_su_curso(): void
    {
        // Esquema anterior.
        Schema::create('curso', function (Blueprint $table) {
            $table->increments('id_curso');
            $table->decimal('costo_inscripcion', 10, 2)->default(0);
        });
        Schema::create('inscripcion', function (Blueprint $table) {
            $table->increments('id_inscripcion');
            $table->unsignedInteger('id_curso');
            $table->string('situacion_pago');
            $table->decimal('monto_pagado', 10, 2)->default(0);
            $table->string('direccion_actual')->nullable();
        });
        Schema::create('pago', function (Blueprint $table) {
            $table->increments('id_pago');
            $table->unsignedInteger('id_inscripcion');
            $table->decimal('monto', 10, 2);
        });

        DB::table('curso')->insert([['id_curso' => 1, 'costo_inscripcion' => 500], ['id_curso' => 2, 'costo_inscripcion' => 150]]);
        DB::table('inscripcion')->insert([
            ['id_inscripcion' => 1, 'id_curso' => 1, 'situacion_pago' => 'PAGO_COMPLETO', 'monto_pagado' => 500, 'direccion_actual' => 'Calle vieja 1'],
            ['id_inscripcion' => 2, 'id_curso' => 2, 'situacion_pago' => 'DESCUENTO', 'monto_pagado' => 100, 'direccion_actual' => null],
        ]);
        // Un abono parcial que ya existía: no se borra.
        DB::table('pago')->insert(['id_inscripcion' => 2, 'monto' => 100]);

        $migracion = require database_path('migrations/2026_12_23_000005_agrega_costo_acordado_a_inscripcion.php');
        $migracion->up();
        $migracion->up();

        $this->assertTrue(Schema::hasColumn('inscripcion', 'costo_acordado'));
        $this->assertEquals([1 => 500, 2 => 150], DB::table('inscripcion')->pluck('costo_acordado', 'id_inscripcion')->map(fn ($v) => (float) $v)->all());

        // Los datos viejos se conservan.
        $this->assertSame('Calle vieja 1', DB::table('inscripcion')->where('id_inscripcion', 1)->value('direccion_actual'));
        $this->assertSame(1, DB::table('pago')->count());
        $this->assertEquals(100, DB::table('inscripcion')->where('id_inscripcion', 2)->value('monto_pagado'));
    }
}
