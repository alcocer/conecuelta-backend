<?php

namespace Tests\Feature;

use App\Services\PermisoAreaService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fase 4: la migración 2026_12_23_000004 agrega número de empleado y área a
 * administrador y director, marca como general solo al usuario "admin", crea
 * administrador_permiso y les da todas las áreas a los administradores que ya
 * existían (se puede correr dos veces sin duplicar).
 */
class MigracionPermisosAdministradoresTest extends TestCase
{
    use RefreshDatabase;

    public function test_marca_al_general_y_da_todas_las_areas_a_los_existentes(): void
    {
        // Esquema anterior.
        Schema::create('usuario', function (Blueprint $table) {
            $table->increments('id_usuario');
            $table->string('usuario_login', 50);
            $table->string('rol');
        });
        Schema::create('administrador', function (Blueprint $table) {
            $table->unsignedInteger('id_administrador')->primary();
            $table->string('nivel_acceso', 50)->nullable();
        });
        Schema::create('director', function (Blueprint $table) {
            $table->unsignedInteger('id_director')->primary();
        });

        DB::table('usuario')->insert([
            ['id_usuario' => 1, 'usuario_login' => 'admin', 'rol' => 'ADMINISTRADOR'],
            ['id_usuario' => 2, 'usuario_login' => 'otro.admin', 'rol' => 'ADMINISTRADOR'],
            ['id_usuario' => 3, 'usuario_login' => 'admin2', 'rol' => 'DIRECTOR'],
        ]);
        DB::table('administrador')->insert([['id_administrador' => 1, 'nivel_acceso' => 'TOTAL'], ['id_administrador' => 2, 'nivel_acceso' => 'TOTAL']]);
        DB::table('director')->insert(['id_director' => 3]);

        $migracion = require database_path('migrations/2026_12_23_000004_agrega_datos_y_permisos_de_administradores.php');
        $migracion->up();
        $migracion->up();

        foreach (['administrador', 'director'] as $tabla) {
            $this->assertTrue(Schema::hasColumn($tabla, 'numero_empleado'), "$tabla.numero_empleado");
            $this->assertTrue(Schema::hasColumn($tabla, 'area'), "$tabla.area");
        }

        // Solo "admin" queda como general.
        $this->assertSame([1 => 1, 2 => 0], DB::table('administrador')->pluck('es_general', 'id_administrador')->map(fn ($v) => (int) $v)->all());

        // Todos los administradores existentes tienen las 12 áreas, sin duplicados.
        $total = count(PermisoAreaService::AREAS);
        $this->assertSame($total, DB::table('administrador_permiso')->where('id_administrador', 2)->count());
        $this->assertSame($total * 2, DB::table('administrador_permiso')->count());

        // El número de empleado es único dentro de cada tabla.
        DB::table('administrador')->where('id_administrador', 1)->update(['numero_empleado' => 'EMP-1']);
        DB::table('director')->where('id_director', 3)->update(['numero_empleado' => 'EMP-1']);
        $this->expectException(QueryException::class);
        DB::table('administrador')->where('id_administrador', 2)->update(['numero_empleado' => 'EMP-1']);
    }
}
