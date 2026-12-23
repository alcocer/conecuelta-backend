<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fase 3: la migración 2026_12_23_000003 agrega las partes de la dirección a
 * usuario y casa_cultura, copia la dirección anterior a "calle" sin borrarla
 * y no pisa una calle ya capturada (se puede correr dos veces).
 */
class MigracionDireccionPorPartesTest extends TestCase
{
    use RefreshDatabase;

    public function test_agrega_las_columnas_y_copia_la_direccion_a_calle(): void
    {
        // Esquema anterior: solo "direccion" (y "referencia" en usuario).
        Schema::create('usuario', function (Blueprint $table) {
            $table->increments('id_usuario');
            $table->string('direccion')->nullable();
            $table->string('referencia')->nullable();
        });
        Schema::create('casa_cultura', function (Blueprint $table) {
            $table->increments('id_casa_cultura');
            $table->string('municipio')->nullable();
            $table->string('direccion')->nullable();
            $table->string('codigo_postal', 10)->nullable();
        });

        DB::table('usuario')->insert([
            ['id_usuario' => 1, 'direccion' => 'Col. Centro, Tuxtla Gutiérrez', 'referencia' => 'Casa azul'],
            ['id_usuario' => 2, 'direccion' => null, 'referencia' => null],
            ['id_usuario' => 3, 'direccion' => '', 'referencia' => null],
        ]);
        DB::table('casa_cultura')->insert(['id_casa_cultura' => 1, 'municipio' => 'Ocosingo', 'direccion' => 'Av. Central 1', 'codigo_postal' => '29950']);

        $migracion = require database_path('migrations/2026_12_23_000003_divide_direccion_en_partes.php');
        $migracion->up();

        foreach (['calle', 'numero', 'colonia', 'municipio', 'cp', 'referencia', 'direccion'] as $columna) {
            $this->assertTrue(Schema::hasColumn('usuario', $columna), "usuario.$columna");
        }
        foreach (['calle', 'numero', 'colonia', 'municipio', 'codigo_postal', 'referencia', 'direccion'] as $columna) {
            $this->assertTrue(Schema::hasColumn('casa_cultura', $columna), "casa_cultura.$columna");
        }

        // Se copia a calle y la dirección anterior se conserva.
        $this->assertSame(['calle' => 'Col. Centro, Tuxtla Gutiérrez', 'direccion' => 'Col. Centro, Tuxtla Gutiérrez', 'referencia' => 'Casa azul'],
            (array) DB::table('usuario')->where('id_usuario', 1)->first(['calle', 'direccion', 'referencia']));
        $this->assertNull(DB::table('usuario')->where('id_usuario', 2)->value('calle'));
        $this->assertNull(DB::table('usuario')->where('id_usuario', 3)->value('calle'));
        $this->assertSame(['calle' => 'Av. Central 1', 'municipio' => 'Ocosingo', 'codigo_postal' => '29950'],
            (array) DB::table('casa_cultura')->first(['calle', 'municipio', 'codigo_postal']));

        // Una segunda corrida no pisa una calle ya editada.
        DB::table('usuario')->where('id_usuario', 1)->update(['calle' => 'Calle Nueva']);
        $migracion->up();
        $this->assertSame('Calle Nueva', DB::table('usuario')->where('id_usuario', 1)->value('calle'));
    }
}
