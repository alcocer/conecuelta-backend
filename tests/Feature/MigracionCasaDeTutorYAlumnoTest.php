<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * La migración que agrega id_casa_cultura a tutor y alumno conserva los datos
 * y solo asigna la casa cuando se puede deducir.
 */
class MigracionCasaDeTutorYAlumnoTest extends TestCase
{
    use RefreshDatabase;

    public function test_asigna_la_casa_deducible_y_deja_en_null_lo_que_no_se_puede_deducir(): void
    {
        // Esquema "viejo", sin id_casa_cultura en tutor ni alumno.
        Schema::create('casa_cultura', fn (Blueprint $t) => $t->increments('id_casa_cultura'));
        Schema::create('tutor', function (Blueprint $t) {
            $t->increments('id_tutor');
            $t->string('nombre');
            $t->string('foto')->nullable();
        });
        Schema::create('alumno', function (Blueprint $t) {
            $t->unsignedInteger('id_alumno')->primary();
            $t->unsignedInteger('id_tutor');
            $t->string('tipo_tutor')->nullable();
        });
        Schema::create('curso', function (Blueprint $t) {
            $t->increments('id_curso');
            $t->unsignedInteger('id_casa_cultura');
        });
        Schema::create('inscripcion', function (Blueprint $t) {
            $t->increments('id_inscripcion');
            $t->unsignedInteger('id_alumno');
            $t->unsignedInteger('id_curso');
            $t->date('fecha_inscripcion');
        });

        DB::table('casa_cultura')->insert([['id_casa_cultura' => 1], ['id_casa_cultura' => 2]]);
        DB::table('curso')->insert([['id_curso' => 10, 'id_casa_cultura' => 1], ['id_curso' => 20, 'id_casa_cultura' => 2]]);
        DB::table('tutor')->insert([
            ['id_tutor' => 1, 'nombre' => 'Solo casa 1'],
            ['id_tutor' => 2, 'nombre' => 'Hijos en dos casas'],
            ['id_tutor' => 3, 'nombre' => 'Sin alumnos'],
            ['id_tutor' => 4, 'nombre' => 'Su alumno no tiene inscripciones'],
        ]);
        DB::table('alumno')->insert([
            ['id_alumno' => 100, 'id_tutor' => 1], // inscrito en casa 1 y luego en casa 2 → la más reciente (2)
            ['id_alumno' => 101, 'id_tutor' => 2], // casa 1
            ['id_alumno' => 102, 'id_tutor' => 2], // casa 2
            ['id_alumno' => 103, 'id_tutor' => 4], // sin inscripciones
        ]);
        DB::table('inscripcion')->insert([
            ['id_alumno' => 100, 'id_curso' => 10, 'fecha_inscripcion' => '2026-01-10'],
            ['id_alumno' => 100, 'id_curso' => 20, 'fecha_inscripcion' => '2026-08-10'],
            ['id_alumno' => 101, 'id_curso' => 10, 'fecha_inscripcion' => '2026-01-10'],
            ['id_alumno' => 102, 'id_curso' => 20, 'fecha_inscripcion' => '2026-01-10'],
        ]);

        $migracion = require database_path('migrations/2026_12_23_000001_agrega_casa_cultura_a_tutor_y_alumno.php');
        $migracion->up();

        $casaAlumno = DB::table('alumno')->pluck('id_casa_cultura', 'id_alumno')->map(fn ($v) => $v === null ? null : (int) $v)->all();
        $this->assertSame([100 => 2, 101 => 1, 102 => 2, 103 => null], $casaAlumno);

        $casaTutor = DB::table('tutor')->pluck('id_casa_cultura', 'id_tutor')->map(fn ($v) => $v === null ? null : (int) $v)->all();
        $this->assertSame([1 => 2, 2 => null, 3 => null, 4 => null], $casaTutor);

        // Volver a correrla no cambia nada ni falla.
        $migracion->up();
        $this->assertSame(4, DB::table('tutor')->count());
        $this->assertSame(4, DB::table('alumno')->count());
    }
}
