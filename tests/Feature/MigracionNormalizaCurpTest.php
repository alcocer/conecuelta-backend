<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Fase 2: la migración 2026_12_23_000002 pasa los CURP existentes a
 * mayúsculas, copia el CURP válido del documento del maestro a maestro.curp y
 * no pierde ni pisa datos (se puede correr dos veces).
 */
class MigracionNormalizaCurpTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    public function test_normaliza_los_curp_sin_perder_datos(): void
    {
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $casa = $this->crearCasa('Casa A');
        $director = $this->crearDirector('directora', $casa)->usuario;
        $director->update(['documento_identidad' => ' gomc800101hcsrrr09']);

        // Maestro 1: curp vacío y documento con CURP válido → se copia.
        $maestro1 = $this->crearMaestro('maestro1', $casa);
        $maestro1->usuario->update(['documento_identidad' => 'lopm900215mcsprr01']);
        // Maestro 2: documento que no es CURP → se queda sin curp.
        $maestro2 = $this->crearMaestro('maestro2', $casa);
        $maestro2->usuario->update(['documento_identidad' => 'CURP-MTR002']);
        // Maestro 3: ya tiene curp en minúsculas → se pasa a mayúsculas; su documento no se toca.
        $maestro3 = $this->crearMaestro('maestro3', $casa);
        $maestro3->update(['curp' => 'peaj850505mcsrrn04']);
        $maestro3->usuario->update(['documento_identidad' => 'OTRO-DOC']);

        $tutor = $this->crearTutor('Tutor', $casa, 'baca010101hcsrrr02 ');
        $alumno = $this->crearAlumno('Alumno', $casa, $tutor, 'raca020202mcsrrr03');

        $migracion = require database_path('migrations/2026_12_23_000002_normaliza_curp_existente.php');
        $migracion->up();
        $migracion->up();

        $this->assertSame('GOMC800101HCSRRR09', DB::table('usuario')->where('id_usuario', $director->id_usuario)->value('documento_identidad'));
        $this->assertSame('LOPM900215MCSPRR01', DB::table('maestro')->where('id_maestro', $maestro1->id_maestro)->value('curp'));
        $this->assertNull(DB::table('maestro')->where('id_maestro', $maestro2->id_maestro)->value('curp'));
        $this->assertSame('PEAJ850505MCSRRN04', DB::table('maestro')->where('id_maestro', $maestro3->id_maestro)->value('curp'));
        $this->assertSame('BACA010101HCSRRR02', DB::table('tutor')->where('id_tutor', $tutor->id_tutor)->value('curp'));
        $this->assertSame('RACA020202MCSRRR03', DB::table('alumno')->where('id_alumno', $alumno->id_alumno)->value('curp'));

        // Los documentos de los maestros se conservan como estaban.
        $this->assertSame('lopm900215mcsprr01', DB::table('usuario')->where('id_usuario', $maestro1->id_maestro)->value('documento_identidad'));
        $this->assertSame('CURP-MTR002', DB::table('usuario')->where('id_usuario', $maestro2->id_maestro)->value('documento_identidad'));
        $this->assertSame('OTRO-DOC', DB::table('usuario')->where('id_usuario', $maestro3->id_maestro)->value('documento_identidad'));
    }
}
