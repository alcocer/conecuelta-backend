<?php

namespace Tests\Feature\Recorrido;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * 1. El escenario se armó completo con los formularios del sistema.
 */
class A01EscenarioTest extends RecorridoTestCase
{
    public function test_el_escenario_quedo_completo(): void
    {
        $cuenta = fn (string $tabla) => DB::table($tabla)->count();

        $this->assertSame(3, $cuenta('administrador'), 'administradores');
        $this->assertSame(1, DB::table('administrador')->where('es_general', 1)->count(), 'administrador general');
        $this->assertSame(2, $cuenta('casa_cultura'), 'casas');
        $this->assertSame(2, $cuenta('director'), 'directores');
        $this->assertSame(4, $cuenta('maestro'), 'maestros');
        $this->assertSame(4, $cuenta('curso'), 'cursos');
        $this->assertSame(6, $cuenta('tutor'), 'tutores');
        $this->assertSame(6, $cuenta('alumno'), 'alumnos');
        $this->assertSame(6, $cuenta('inscripcion'), 'inscripciones');
        $this->assertSame(4, $cuenta('pago'), 'pagos');
        $this->assertSame(4, $cuenta('asistencia'), 'asistencias');
        $this->assertSame(2, $cuenta('constancia'), 'reconocimientos');

        // Permisos de los administradores limitados.
        $areas = fn (string $clave) => DB::table('administrador_permiso')->where('id_administrador', static::$e[$clave])->orderBy('area')->pluck('area')->all();
        $this->assertSame(['casas', 'estadisticas'], $areas('admin_casas'));
        $this->assertNotContains('pagos', $areas('admin_sin_pagos'));
        $this->assertCount(11, $areas('admin_sin_pagos'));

        // Becado y descuento en cada casa, con el costo acordado correcto.
        foreach (['a' => [500, 0, 200], 'b' => [450, 0, 150]] as $k => $costos) {
            foreach ($costos as $i => $costo) {
                $this->assertEquals($costo, DB::table('inscripcion')->where('id_inscripcion', static::$e['insc_'.$k.($i + 1)])->value('costo_acordado'), "costo acordado {$k}".($i + 1));
            }
        }

        // Los documentos de los maestros quedaron en el disco privado.
        foreach (['a1', 'a2', 'b1', 'b2'] as $m) {
            $maestro = DB::table('maestro')->where('id_maestro', static::$e["maestro_{$m}"])->first();
            $this->assertNotNull($maestro->ine_documento, "INE del maestro {$m}");
            $this->assertNotNull($maestro->comprobante_domicilio, "comprobante del maestro {$m}");
            Storage::disk('local')->assertExists([$maestro->ine_documento, $maestro->comprobante_domicilio]);
        }
    }
}
