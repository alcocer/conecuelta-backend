<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Las migraciones 2026_12_29_000007 (baja de personas) y 2026_12_29_000008
 * (historial protegido) agregan sus columnas sin perder datos, llenan los
 * nombres guardados de los registros que ya existían y se pueden correr dos
 * veces.
 */
class MigracionBajaEHistorialTest extends TestCase
{
    use RefreshDatabase;

    public function test_agrega_columnas_y_llena_los_nombres_guardados(): void
    {
        // Esquema anterior.
        Schema::create('usuario', function (Blueprint $table) {
            $table->increments('id_usuario');
            $table->string('nombre');
            $table->string('apellido_paterno');
            $table->string('apellido_materno')->default('SIN APELLIDO');
            $table->string('estado')->default('ACTIVO');
        });
        Schema::create('tutor', function (Blueprint $table) {
            $table->increments('id_tutor');
            $table->string('nombre');
        });
        Schema::create('modificacion', function (Blueprint $table) {
            $table->increments('id_modificacion');
            $table->unsignedInteger('id_usuario');
            $table->string('accion');
            $table->string('entidad', 100);
            $table->string('descripcion');
        });
        Schema::create('pago', function (Blueprint $table) {
            $table->increments('id_pago');
            $table->unsignedInteger('id_usuario_recibio')->nullable();
        });
        Schema::create('constancia', function (Blueprint $table) {
            $table->increments('id_constancia');
            $table->unsignedInteger('firmado_por')->nullable();
        });

        DB::table('usuario')->insert([
            ['id_usuario' => 1, 'nombre' => 'Rosa', 'apellido_paterno' => 'Pérez', 'apellido_materno' => 'SIN APELLIDO', 'estado' => 'ACTIVO'],
            ['id_usuario' => 2, 'nombre' => 'Luis', 'apellido_paterno' => 'Gómez', 'apellido_materno' => 'Ruiz', 'estado' => 'INACTIVO'],
        ]);
        DB::table('tutor')->insert(['id_tutor' => 1, 'nombre' => 'Ana']);
        DB::table('modificacion')->insert(['id_usuario' => 2, 'accion' => 'CREAR', 'entidad' => 'Curso', 'descripcion' => 'Creó un curso']);
        DB::table('pago')->insert([['id_usuario_recibio' => 1], ['id_usuario_recibio' => null]]);
        DB::table('constancia')->insert(['firmado_por' => 2]);

        $baja = require database_path('migrations/2026_12_29_000007_agrega_baja_de_personas.php');
        $historial = require database_path('migrations/2026_12_29_000008_protege_historial.php');
        $baja->up();
        $historial->up();
        $baja->up();
        $historial->up();

        foreach (['fecha_baja', 'motivo_baja'] as $columna) {
            $this->assertTrue(Schema::hasColumn('usuario', $columna));
            $this->assertTrue(Schema::hasColumn('tutor', $columna));
        }
        $this->assertSame('ACTIVO', DB::table('tutor')->where('id_tutor', 1)->value('estado'));
        $this->assertTrue(Schema::hasColumn('modificacion', 'id_registro'));

        // Nombres guardados ("SIN APELLIDO" no se copia).
        $this->assertSame('Luis Gómez Ruiz', DB::table('modificacion')->value('nombre_usuario'));
        $this->assertSame(['Rosa Pérez', null], DB::table('pago')->orderBy('id_pago')->pluck('nombre_recibio')->all());
        $this->assertSame('Luis Gómez Ruiz', DB::table('constancia')->value('nombre_firmante'));

        // id_usuario de la bitácora acepta NULL (para cuando se elimina a la persona).
        DB::table('modificacion')->insert(['id_usuario' => null, 'nombre_usuario' => 'Alguien', 'accion' => 'CREAR', 'entidad' => 'Curso', 'descripcion' => 'x']);
        $this->assertSame(2, DB::table('modificacion')->count());

        // Los datos viejos se conservan.
        $this->assertSame('INACTIVO', DB::table('usuario')->where('id_usuario', 2)->value('estado'));
        $this->assertSame('Creó un curso', DB::table('modificacion')->where('id_modificacion', 1)->value('descripcion'));
    }
}
