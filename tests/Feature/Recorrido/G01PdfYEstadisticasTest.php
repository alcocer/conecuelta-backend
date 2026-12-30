<?php

namespace Tests\Feature\Recorrido;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 2. PDFs y estadísticas: los documentos se generan sin error con los datos
 * de la casa correcta, y las estadísticas (vistas y procedimientos reales de
 * MySQL) cuadran con lo que se registró.
 *
 * Recaudación esperada del escenario:
 *   Casa A: 500 (Alma, pago completo) + 200 (Abril, descuento) = 700
 *   Casa B: 450 (Bruno, pago completo) + 150 (Blanca, descuento) = 600
 */
class G01PdfYEstadisticasTest extends RecorridoTestCase
{
    private const RECAUDACION = ['a' => 700.0, 'b' => 600.0];

    public static function casas(): array
    {
        return ['Casa A' => ['a', 'b'], 'Casa B' => ['b', 'a']];
    }

    #[DataProvider('casas')]
    public function test_comprobante_de_inscripcion_pdf_con_datos_de_su_casa(string $k, string $o): void
    {
        $this->comoWeb("director_{$k}");
        $r = $this->get('/inscripciones/'.static::$e["insc_{$k}1"].'/comprobante')->assertOk();
        $this->assertStringContainsString('application/pdf', $r->headers->get('Content-Type'));
        $pdf = $r->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);

        $texto = $this->textoDelPdf($pdf);
        $this->assertStringContainsString(self::CASAS[$k]['token'], $texto, 'el comprobante debe mostrar la casa y el alumno correctos');
        $this->assertStringContainsString(self::CASAS[$k]['alumnos'][0][0], $texto);
        $this->assertStringNotContainsString(self::CASAS[$o]['token'], $texto);

        // También desde la API.
        $this->comoApi("director_{$k}");
        $api = $this->get('/api/inscripciones/'.static::$e["insc_{$k}1"].'/comprobante')->assertOk();
        $this->assertStringStartsWith('%PDF', $api->getContent());
    }

    #[DataProvider('casas')]
    public function test_lista_de_asistencia_pdf_con_los_alumnos_del_curso(string $k, string $o): void
    {
        $this->comoWeb("director_{$k}");
        $r = $this->get('/asistencia/pdf?id_curso='.static::$e["curso_{$k}1"])->assertOk();
        $this->assertStringContainsString('application/pdf', $r->headers->get('Content-Type'));
        $texto = $this->textoDelPdf($r->getContent());

        $this->assertStringContainsString(self::CASAS[$k]['cursos'][0][0], $texto);
        $this->assertStringContainsString(self::CASAS[$k]['alumnos'][0][0], $texto);
        $this->assertStringContainsString(self::CASAS[$k]['alumnos'][1][0], $texto);
        $this->assertStringNotContainsString(self::CASAS[$k]['alumnos'][2][0], $texto, 'no debe incluir alumnos de otro curso');
        $this->assertStringNotContainsString(self::CASAS[$o]['token'], $texto);
    }

    #[DataProvider('casas')]
    public function test_reconocimiento_se_genera_con_datos_de_su_casa(string $k, string $o): void
    {
        $this->comoWeb("director_{$k}");
        $r = $this->get('/constancias/'.static::$e["constancia_{$k}"])->assertOk();
        $r->assertSee(self::CASAS[$k]['alumnos'][0][0])->assertSee(self::CASAS[$k]['cursos'][0][0])->assertDontSee(self::CASAS[$o]['token']);

        // Se genera como página imprimible (botón Imprimir), no como PDF descargable.
        $this->assertStringContainsString('text/html', $r->headers->get('Content-Type'));
        $r->assertSee('window.print()', false);
    }

    public function test_recaudacion_por_casa_cuadra_con_los_pagos(): void
    {
        foreach (['a', 'b'] as $k) {
            $suma = (float) DB::table('pago')->join('inscripcion', 'inscripcion.id_inscripcion', '=', 'pago.id_inscripcion')
                ->join('curso', 'curso.id_curso', '=', 'inscripcion.id_curso')
                ->where('curso.id_casa_cultura', static::$e["casa_{$k}"])->sum('pago.monto');
            $this->assertEquals(self::RECAUDACION[$k], $suma, "pagos registrados casa {$k}");

            $vista = DB::selectOne('SELECT total_recaudado, total_pagos FROM vw_recaudacion_por_casa WHERE id_casa_cultura = ?', [static::$e["casa_{$k}"]]);
            $this->assertEquals(self::RECAUDACION[$k], (float) $vista->total_recaudado, "vw_recaudacion_por_casa casa {$k}");
            $this->assertEquals(2, $vista->total_pagos);
        }

        // API como administrador: las dos casas.
        $this->comoApi('general');
        $filas = collect($this->getJson('/api/estadisticas/recaudacion-por-casa')->assertOk()->json())->keyBy('id_casa_cultura');
        $this->assertEquals(self::RECAUDACION['a'], (float) $filas[static::$e['casa_a']]['total_recaudado']);
        $this->assertEquals(self::RECAUDACION['b'], (float) $filas[static::$e['casa_b']]['total_recaudado']);

        // API como director: solo su casa.
        $this->comoApi('director_a');
        $filas = $this->getJson('/api/estadisticas/recaudacion-por-casa')->assertOk()->json();
        $this->assertCount(1, $filas);
        $this->assertEquals(self::RECAUDACION['a'], (float) $filas[0]['total_recaudado']);

        // Pantalla de estadísticas del director A.
        $this->comoWeb('director_a');
        $this->get('/estadisticas')->assertOk()->assertSee('700')->assertDontSee('Berriozabal');
    }

    public function test_procedimientos_de_recaudacion_por_fechas_y_mensual(): void
    {
        $this->comoApi('general');
        $rango = collect($this->getJson('/api/estadisticas/recaudacion-por-rango-fechas?fecha_inicio=2026-12-01&fecha_fin=2026-12-31')->assertOk()->json())->keyBy('id_casa_cultura');
        foreach (['a', 'b'] as $k) {
            $this->assertEquals(self::RECAUDACION[$k], (float) $rango[static::$e["casa_{$k}"]]['total_recaudado'], "sp_recaudacion_por_rango_fechas casa {$k}");
        }
        // Un rango sin pagos no suma nada.
        $vacio = collect($this->getJson('/api/estadisticas/recaudacion-por-rango-fechas?fecha_inicio=2026-01-01&fecha_fin=2026-11-30')->assertOk()->json());
        $this->assertEquals(0, $vacio->sum(fn ($f) => (float) $f['total_recaudado']));

        // Los pagos del escenario son de diciembre de 2026 (una fecha de pago no puede ser futura).
        $mensual = collect($this->getJson('/api/estadisticas/recaudacion-mensual?anio=2026')->assertOk()->json());
        $this->assertEquals(1300, $mensual->sum(fn ($f) => (float) $f['total_recaudado']), 'sp_recaudacion_mensual 2026');

        $this->comoApi('director_b');
        $soloB = collect($this->getJson('/api/estadisticas/recaudacion-mensual?anio=2026')->assertOk()->json());
        $this->assertEquals(self::RECAUDACION['b'], $soloB->sum(fn ($f) => (float) $f['total_recaudado']));
    }

    public function test_estadisticas_generales_y_por_casa_cuadran(): void
    {
        $this->comoApi('general');
        $g = $this->getJson('/api/estadisticas/generales')->assertOk()->json();
        $this->assertEquals(2, $g['total_casas_cultura']);
        $this->assertEquals(4, $g['total_cursos_activos']);
        $this->assertEquals(6, $g['total_alumnos']);
        $this->assertEquals(4, $g['total_maestros']);
        $this->assertEquals(2, $g['total_constancias_emitidas']);
        $this->assertEquals(1300, (float) $g['total_recaudado_general']);

        $porCasa = fn (string $url, string $campo) => collect($this->getJson($url)->assertOk()->json())->keyBy('id_casa_cultura')->map(fn ($f) => (float) $f[$campo]);
        foreach (['a', 'b'] as $k) {
            $id = static::$e["casa_{$k}"];
            $this->assertEquals(3, $porCasa('/api/estadisticas/alumnos-activos-por-casa', 'total_alumnos_activos')[$id], "alumnos activos {$k}");
            $this->assertEquals(2, $porCasa('/api/estadisticas/cursos-por-casa', 'total_cursos')[$id], "cursos {$k}");
            $this->assertEquals(1, $porCasa('/api/estadisticas/constancias-por-casa', 'total_constancias')[$id], "reconocimientos {$k}");
            $this->assertEquals(2, $porCasa('/api/estadisticas/maestros-por-casa', 'total_maestros')[$id], "maestros {$k}");
            $this->assertEquals(20, $porCasa('/api/estadisticas/maestros-por-casa', 'total_horas_asignadas')[$id], "horas {$k}");
        }

        // Top de cursos de la Casa A: Pintura (2 inscritos) primero.
        $top = $this->getJson('/api/estadisticas/top-cursos?id_casa_cultura='.static::$e['casa_a'])->assertOk()->json();
        $this->assertSame('Pintura Arandas', $top[0]['nombre_curso']);
        $this->assertEquals(2, $top[0]['total_inscritos']);

        // Asistencia por curso: Pintura tiene 2 registros y 1 presente (50 %).
        $asistencia = collect($this->getJson('/api/estadisticas/asistencia-por-curso')->assertOk()->json())->firstWhere('id_curso', static::$e['curso_a1']);
        $this->assertEquals(2, $asistencia['total_registros']);
        $this->assertEquals(1, $asistencia['total_presentes']);
    }

    public function test_estadisticas_de_una_casa_con_sp_estadisticas_casa(): void
    {
        $this->comoApi('director_a');
        $r = $this->getJson('/api/estadisticas/casas/'.static::$e['casa_a']);
        $this->assertSame(200, $r->getStatusCode(), 'sp_estadisticas_casa respondió '.$r->getStatusCode().' (ver laravel.log)');
        $this->assertEquals(self::RECAUDACION['a'], (float) $r->json('recaudacion_total'));
        $this->assertEquals(3, $r->json('alumnos_activos'));
        $this->assertEquals(1, $r->json('constancias_emitidas'));
    }
}
