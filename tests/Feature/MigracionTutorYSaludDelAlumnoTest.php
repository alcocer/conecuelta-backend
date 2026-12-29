<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migraciones 2026_12_29_000011 (revisa el nombre del tutor escrito en el
 * alumno contra el tutor ligado) y 000012 (separa enfermedades y alergias).
 * Las dos conservan las columnas viejas y se pueden correr dos veces.
 */
class MigracionTutorYSaludDelAlumnoTest extends TestCase
{
    use RefreshDatabase;

    /** Esquema anterior del alumno y su tutor. */
    private function esquemaAnterior(): void
    {
        Schema::create('tutor', function (Blueprint $t) {
            $t->increments('id_tutor');
            $t->string('nombre');
            $t->string('apellido_paterno');
            $t->string('apellido_materno')->default('SIN APELLIDO');
        });
        Schema::create('alumno', function (Blueprint $t) {
            $t->unsignedInteger('id_alumno')->primary();
            $t->string('nombre');
            $t->string('apellido_paterno');
            $t->boolean('padece_enfermedad')->default(false);
            $t->string('descripcion_enfermedad_alergia')->nullable();
            $t->string('nombre_padre_madre_tutor')->nullable();
            $t->string('parentesco_tutor')->nullable();
            $t->unsignedInteger('id_tutor')->nullable();
        });
        DB::table('tutor')->insert([
            ['id_tutor' => 1, 'nombre' => 'María', 'apellido_paterno' => 'López', 'apellido_materno' => 'Pérez'],
            ['id_tutor' => 2, 'nombre' => 'Juan', 'apellido_paterno' => 'Gómez', 'apellido_materno' => 'SIN APELLIDO'],
        ]);
    }

    private function alumno(int $id, array $datos): array
    {
        return array_merge(['id_alumno' => $id, 'nombre' => "Alumno{$id}", 'apellido_paterno' => 'Prueba', 'id_tutor' => 1,
            'padece_enfermedad' => false, 'descripcion_enfermedad_alergia' => null, 'nombre_padre_madre_tutor' => null, 'parentesco_tutor' => null], $datos);
    }

    public function test_la_migracion_del_tutor_detecta_nombres_que_no_coinciden_y_alumnos_sin_tutor(): void
    {
        $this->esquemaAnterior();
        DB::table('alumno')->insert([
            // Coincide sin importar mayúsculas, acentos ni espacios.
            $this->alumno(1, ['nombre_padre_madre_tutor' => '  maria   LOPEZ perez ', 'parentesco_tutor' => 'MADRE']),
            // Sin apellido materno del tutor ("SIN APELLIDO" no cuenta).
            $this->alumno(2, ['nombre_padre_madre_tutor' => 'Juan Gómez', 'id_tutor' => 2]),
            // No coincide.
            $this->alumno(3, ['nombre_padre_madre_tutor' => 'Rosa Pinto Vidal', 'parentesco_tutor' => 'MADRE']),
            // Sin tutor ligado.
            $this->alumno(4, ['nombre_padre_madre_tutor' => 'Pedro Chan', 'id_tutor' => null]),
            $this->alumno(5, ['id_tutor' => 99]),
            // Sin texto y con tutor: no hay nada que revisar.
            $this->alumno(6, []),
        ]);

        $migracion = require database_path('migrations/2026_12_29_000011_revisa_nombre_del_tutor_en_alumno.php');
        $this->assertSame([3, 4, 5], array_column($migracion::revisar(), 'id_alumno'));
        $this->assertSame('María López Pérez', $migracion::revisar()[0]['tutor']);
        $this->assertNull($migracion::revisar()[1]['tutor']);

        Log::spy();
        $migracion->up();
        $migracion->up();
        Log::shouldHaveReceived('warning')->withArgs(fn ($m) => str_contains($m, 'alumno 3 «Alumno3 Prueba»: texto "Rosa Pinto Vidal" / tutor ligado "María López Pérez"')
            && str_contains($m, 'alumno 4 «Alumno4 Prueba»: texto "Pedro Chan" / SIN TUTOR LIGADO')
            && str_contains($m, 'alumno 5 «Alumno5 Prueba»')
            && ! str_contains($m, 'Alumno1') && ! str_contains($m, 'Alumno2') && ! str_contains($m, 'Alumno6'));

        // La columna y el parentesco se conservan.
        $this->assertSame('Rosa Pinto Vidal', DB::table('alumno')->where('id_alumno', 3)->value('nombre_padre_madre_tutor'));
        $this->assertSame('MADRE', DB::table('alumno')->where('id_alumno', 3)->value('parentesco_tutor'));
    }

    public function test_la_migracion_de_salud_copia_la_enfermedad_y_lista_los_textos_que_mencionan_alergias(): void
    {
        $this->esquemaAnterior();
        DB::table('alumno')->insert([
            $this->alumno(1, ['padece_enfermedad' => true, 'descripcion_enfermedad_alergia' => ' Asma ']),
            $this->alumno(2, ['padece_enfermedad' => true, 'descripcion_enfermedad_alergia' => 'ALÉRGICO a la penicilina y asma']),
            $this->alumno(3, ['padece_enfermedad' => false, 'descripcion_enfermedad_alergia' => 'alergia al polen']),
            $this->alumno(4, ['padece_enfermedad' => false]),
            $this->alumno(5, ['padece_enfermedad' => true, 'descripcion_enfermedad_alergia' => '']),
        ]);

        Log::spy();
        $migracion = require database_path('migrations/2026_12_29_000012_separa_enfermedades_y_alergias_del_alumno.php');
        $migracion->up();
        $migracion->up();

        foreach (['tiene_enfermedad', 'enfermedades', 'tiene_alergia', 'alergias'] as $columna) {
            $this->assertTrue(Schema::hasColumn('alumno', $columna), $columna);
        }
        $filas = DB::table('alumno')->orderBy('id_alumno')->get()->keyBy('id_alumno');
        $this->assertEquals([1, 'Asma'], [$filas[1]->tiene_enfermedad, $filas[1]->enfermedades]);
        $this->assertEquals([1, 'ALÉRGICO a la penicilina y asma'], [$filas[2]->tiene_enfermedad, $filas[2]->enfermedades]);
        $this->assertEquals([0, null], [$filas[3]->tiene_enfermedad, $filas[3]->enfermedades]);
        $this->assertEquals([0, null], [$filas[4]->tiene_enfermedad, $filas[4]->enfermedades]);
        $this->assertEquals([1, null], [$filas[5]->tiene_enfermedad, $filas[5]->enfermedades]);
        // Las alergias quedan sin registrar.
        $this->assertSame(5, DB::table('alumno')->whereNull('tiene_alergia')->whereNull('alergias')->count());

        // Lista los que mencionan alergias (sin importar acentos ni mayúsculas).
        $this->assertSame([2, 3], array_column($migracion::mencionanAlergias(), 'id_alumno'));
        Log::shouldHaveReceived('warning')->withArgs(fn ($m) => str_contains($m, 'alumno 2 «Alumno2 Prueba»: "ALÉRGICO a la penicilina y asma"')
            && str_contains($m, 'alumno 3 «Alumno3 Prueba»: "alergia al polen"') && ! str_contains($m, 'Asma"'));

        // Las columnas viejas se conservan.
        $this->assertSame('alergia al polen', DB::table('alumno')->where('id_alumno', 3)->value('descripcion_enfermedad_alergia'));
    }
}
