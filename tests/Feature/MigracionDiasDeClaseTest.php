<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * La migración 2026_12_29_000010 crea curso_dia y convierte el texto libre
 * curso.dias_clase sin importar acentos ni mayúsculas; los que no entiende
 * los deja sin días y los lista. Conserva el texto y se puede correr dos veces.
 */
class MigracionDiasDeClaseTest extends TestCase
{
    use RefreshDatabase;

    private function migracion(): object
    {
        return require database_path('migrations/2026_12_29_000010_crea_dias_de_clase_del_curso.php');
    }

    public function test_convierte_los_textos_comunes(): void
    {
        $m = $this->migracion();
        $casos = [
            'Lunes, Miércoles, Viernes' => ['LUNES', 'MIERCOLES', 'VIERNES'],
            'MIERCOLES y viernes' => ['MIERCOLES', 'VIERNES'],
            'Martes, Jueves' => ['MARTES', 'JUEVES'],
            'Lunes a Viernes' => ['LUNES', 'MARTES', 'MIERCOLES', 'JUEVES', 'VIERNES'],
            'lunes a viernes y sábado' => ['LUNES', 'MARTES', 'MIERCOLES', 'JUEVES', 'VIERNES', 'SABADO'],
            'Sábados' => ['SABADO'],
            'sab. y dom.' => ['SABADO', 'DOMINGO'],
            'Mar-Jue' => ['MARTES', 'JUEVES'],
            'Los días martes' => ['MARTES'],
            'Viernes, lunes' => ['LUNES', 'VIERNES'],
            'Jueves al Sábado' => ['JUEVES', 'VIERNES', 'SABADO'],
        ];
        foreach ($casos as $texto => $esperado) {
            $this->assertSame($esperado, $m::convertir($texto), $texto);
        }

        // Lo que no se puede interpretar completo no se convierte.
        foreach (['L-M-V', 'Lunes por la tarde', 'Viernes a Lunes', 'Lunes a', 'Todos los días', '---'] as $texto) {
            $this->assertNull($m::convertir($texto), $texto);
        }
    }

    public function test_crea_la_tabla_convierte_y_lista_los_que_no_pudo(): void
    {
        // Esquema anterior.
        Schema::create('curso', function (Blueprint $t) {
            $t->increments('id_curso');
            $t->string('nombre_curso');
            $t->string('dias_clase')->nullable();
        });
        DB::table('curso')->insert([
            ['id_curso' => 1, 'nombre_curso' => 'Danza', 'dias_clase' => 'Lunes, Miércoles, Viernes'],
            ['id_curso' => 2, 'nombre_curso' => 'Teatro', 'dias_clase' => 'LUNES A VIERNES'],
            ['id_curso' => 3, 'nombre_curso' => 'Pintura', 'dias_clase' => 'L-M-V'],
            ['id_curso' => 4, 'nombre_curso' => 'Música', 'dias_clase' => null],
            ['id_curso' => 5, 'nombre_curso' => 'Canto', 'dias_clase' => 'sábados por la mañana'],
        ]);

        Log::spy();
        $migracion = $this->migracion();
        $migracion->up();
        $migracion->up();

        $this->assertTrue(Schema::hasTable('curso_dia'));
        $dias = fn (int $id) => DB::table('curso_dia')->where('id_curso', $id)->orderBy('dia')->pluck('dia')->all();
        $this->assertSame(['LUNES', 'MIERCOLES', 'VIERNES'], $dias(1));
        $this->assertSame(['JUEVES', 'LUNES', 'MARTES', 'MIERCOLES', 'VIERNES'], $dias(2));
        $this->assertSame([], $dias(3));
        $this->assertSame([], $dias(4));
        $this->assertSame([], $dias(5));
        $this->assertSame(8, DB::table('curso_dia')->count(), 'correrla dos veces no duplica');

        // Lista los que no pudo convertir (cada vez que corre, mientras sigan sin días).
        Log::shouldHaveReceived('warning')->withArgs(fn ($m) => str_contains($m, 'curso 3 «Pintura»: "L-M-V"')
            && str_contains($m, 'curso 5 «Canto»: "sábados por la mañana"')
            && ! str_contains($m, 'Danza') && ! str_contains($m, 'Música'));

        // El texto original se conserva como respaldo.
        $this->assertSame('L-M-V', DB::table('curso')->where('id_curso', 3)->value('dias_clase'));
    }
}
