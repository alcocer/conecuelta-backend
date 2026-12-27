<?php

namespace Tests\Feature;

use App\Services\CatalogoMunicipiosService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * La migración 2026_12_26_000006 crea y llena el catálogo de municipios,
 * agrega cve_mun a usuario, tutor y casa_cultura y lo llena comparando el
 * texto anterior sin importar acentos, mayúsculas ni espacios de más.
 */
class MigracionMunicipiosTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRACION = 'migrations/2026_12_26_000006_crea_catalogo_de_municipios.php';

    public function test_normaliza_los_nombres_para_compararlos(): void
    {
        $this->assertSame('tuxtla gutierrez', CatalogoMunicipiosService::normalizar('  Tuxtla   GUTIÉRREZ '));
        $this->assertSame('101', CatalogoMunicipiosService::claveDe('tuxtla gutierrez'));
        $this->assertSame('019', CatalogoMunicipiosService::claveDe('COMITAN DE DOMINGUEZ'));
        $this->assertSame('017', CatalogoMunicipiosService::claveDe('Cintalapa'));
        $this->assertSame('008', CatalogoMunicipiosService::claveDe('angel albino corzo'));
        $this->assertNull(CatalogoMunicipiosService::claveDe('Tuxtla'));
        $this->assertNull(CatalogoMunicipiosService::claveDe(''));
    }

    public function test_llena_cve_mun_con_y_sin_acentos_y_conserva_el_texto(): void
    {
        // Esquema anterior: el municipio solo como texto. El catálogo se borra
        // para comprobar que la migración lo crea.
        Schema::drop('municipio');
        Schema::create('usuario', function (Blueprint $t) {
            $t->increments('id_usuario');
            $t->string('colonia')->nullable();
            $t->string('municipio', 100)->nullable();
        });
        Schema::create('tutor', function (Blueprint $t) {
            $t->increments('id_tutor');
            $t->string('municipio', 100)->nullable();
        });
        Schema::create('casa_cultura', function (Blueprint $t) {
            $t->increments('id_casa_cultura');
            $t->string('municipio', 100)->nullable();
        });

        DB::table('usuario')->insert([
            ['id_usuario' => 1, 'municipio' => 'tuxtla gutierrez'],
            ['id_usuario' => 2, 'municipio' => '  San   Cristóbal de las CASAS '],
            ['id_usuario' => 3, 'municipio' => 'Tuxtla'],
            ['id_usuario' => 4, 'municipio' => null],
            ['id_usuario' => 5, 'municipio' => ''],
        ]);
        DB::table('tutor')->insert([
            ['id_tutor' => 1, 'municipio' => 'COMITÁN DE DOMÍNGUEZ'],
            ['id_tutor' => 2, 'municipio' => 'Cintalapa'],
        ]);
        DB::table('casa_cultura')->insert([
            ['id_casa_cultura' => 1, 'municipio' => 'Chiapa de Corzo'],
            ['id_casa_cultura' => 2, 'municipio' => 'Ciudad Inventada'],
        ]);

        $migracion = require database_path(self::MIGRACION);
        $migracion->up();

        $this->assertSame(124, DB::table('municipio')->count());
        foreach (['usuario', 'tutor', 'casa_cultura'] as $tabla) {
            $this->assertTrue(Schema::hasColumn($tabla, 'cve_mun'), "$tabla.cve_mun");
            $this->assertTrue(Schema::hasColumn($tabla, 'municipio'), "$tabla.municipio se conserva");
        }

        $claves = fn (string $tabla, string $llave) => DB::table($tabla)->orderBy($llave)->pluck('cve_mun', $llave)->all();
        $this->assertSame([1 => '101', 2 => '078', 3 => null, 4 => null, 5 => null], $claves('usuario', 'id_usuario'));
        $this->assertSame([1 => '019', 2 => '017'], $claves('tutor', 'id_tutor'));
        $this->assertSame([1 => '027', 2 => null], $claves('casa_cultura', 'id_casa_cultura'));

        // El texto no se toca.
        $this->assertSame('tuxtla gutierrez', DB::table('usuario')->where('id_usuario', 1)->value('municipio'));
        $this->assertSame('Cintalapa', DB::table('tutor')->where('id_tutor', 2)->value('municipio'));

        // Informa los que no coincidieron.
        $this->assertSame([
            ['tabla' => 'usuario', 'id' => 3, 'municipio' => 'Tuxtla'],
            ['tabla' => 'casa_cultura', 'id' => 2, 'municipio' => 'Ciudad Inventada'],
        ], $migracion->sinCoincidencia);

        // Una segunda corrida no duplica el catálogo ni pisa una clave ya elegida.
        DB::table('usuario')->where('id_usuario', 3)->update(['cve_mun' => '102']);
        $migracion->up();
        $this->assertSame(124, DB::table('municipio')->count());
        $this->assertSame('102', DB::table('usuario')->where('id_usuario', 3)->value('cve_mun'));
        $this->assertSame([['tabla' => 'casa_cultura', 'id' => 2, 'municipio' => 'Ciudad Inventada']], $migracion->sinCoincidencia);
    }

    public function test_sin_las_tablas_solo_crea_el_catalogo(): void
    {
        DB::table('municipio')->delete();

        $migracion = require database_path(self::MIGRACION);
        $migracion->up();

        $this->assertSame(124, DB::table('municipio')->count());
        $this->assertFalse(Schema::hasTable('usuario'));
    }
}
