<?php

namespace Tests\Feature\Recorrido;

use Illuminate\Support\Facades\DB;

/**
 * Inscribir y cobrar en un solo paso sobre MySQL: el pago inválido deshace
 * también la inscripción (transacción real con bloqueo de filas) y el pago
 * registrado así cuenta en las estadísticas de recaudación.
 */
class E02InscripcionConPagoTest extends RecorridoTestCase
{
    private function inscripciones(string $alumno, string $curso): int
    {
        return DB::table('inscripcion')->where('id_alumno', static::$e[$alumno])->where('id_curso', static::$e[$curso])->count();
    }

    private function recaudado(string $casa): float
    {
        return (float) DB::selectOne('SELECT total_recaudado FROM vw_recaudacion_por_casa WHERE id_casa_cultura = ?', [static::$e[$casa]])->total_recaudado;
    }

    public function test_web_todo_o_nada_y_cuenta_en_la_recaudacion(): void
    {
        $e = static::$e;
        $pagosAntes = DB::table('pago')->count();
        $recaudadoAntes = $this->recaudado('casa_a');
        $this->comoWeb('director_a');

        $this->get('/inscripciones-nueva')->assertOk()->assertSee('id="boton_pago"', false);

        // Andrés (becado en Pintura) se inscribe a Danza ($300): un monto distinto no guarda nada.
        $datos = [
            'id_alumno' => $e['alumno_a2'], 'id_curso' => $e['curso_a2'], 'situacion_pago' => 'PAGO_COMPLETO',
            'registrar_pago' => '1', 'pago' => ['fecha_pago' => '2027-02-01', 'monto' => '250', 'metodo_pago' => 'EFECTIVO'],
        ];
        $this->from('/inscripciones-nueva')->post('/inscripciones', $datos)->assertSessionHasErrors('pago.monto');
        $this->assertSame(0, $this->inscripciones('alumno_a2', 'curso_a2'));
        $this->assertSame($pagosAntes, DB::table('pago')->count());

        // Con el monto correcto se guardan los dos.
        $datos['pago']['monto'] = '300.00';
        $this->post('/inscripciones', $datos)->assertSessionHasNoErrors()
            ->assertSessionHas('exito', fn ($m) => str_starts_with($m, 'Inscripción y pago registrados.'));
        $inscripcion = DB::table('inscripcion')->where('id_alumno', $e['alumno_a2'])->where('id_curso', $e['curso_a2'])->first();
        $this->assertEquals(300, $inscripcion->monto_pagado);
        $this->assertSame(1, DB::table('pago')->where('id_inscripcion', $inscripcion->id_inscripcion)->where('monto', 300)->count());
        $this->assertSame(2, DB::table('modificacion')->where('descripcion', 'like', "%{$inscripcion->numero_folio}%")->count());

        // Estadísticas de recaudación (vista y API).
        $this->assertEquals($recaudadoAntes + 300, $this->recaudado('casa_a'));
        $this->comoApi('director_a');
        $filas = $this->getJson('/api/estadisticas/recaudacion-por-casa')->assertOk()->json();
        $this->assertEquals($recaudadoAntes + 300, (float) $filas[0]['total_recaudado']);
    }

    public function test_api_con_pago_y_administrador_sin_pagos_bloqueado(): void
    {
        $e = static::$e;
        $recaudadoAntes = $this->recaudado('casa_b');

        // Berta (becada en Guitarra) se inscribe a Teatro ($250) con su pago, sin enviar monto.
        $this->comoApi('director_b');
        $this->postJson('/api/inscripciones', [
            'id_alumno' => $e['alumno_b2'], 'id_curso' => $e['curso_b2'],
            'pago' => ['fecha_pago' => '2027-03-01', 'metodo_pago' => 'TRANSFERENCIA'],
        ])->assertCreated()->assertJsonCount(1, 'pagos')->assertJsonPath('pagos.0.metodo_pago', 'TRANSFERENCIA');
        $this->assertEquals($recaudadoAntes + 250, $this->recaudado('casa_b'));

        // El administrador sin el área "Pagos" no llega al formulario ni puede inscribir con pago.
        $this->comoWeb('admin_sin_pagos');
        $this->assertBloqueado($this->get('/inscripciones-nueva'), 'formulario de inscripción');
        $antes = DB::table('pago')->count();
        $this->assertBloqueado($this->post('/inscripciones', [
            'id_alumno' => $e['alumno_a2'], 'id_curso' => $e['curso_a2'], 'situacion_pago' => 'PAGO_COMPLETO',
            'registrar_pago' => '1', 'pago' => ['fecha_pago' => '2027-02-01', 'monto' => '300', 'metodo_pago' => 'EFECTIVO'],
        ]), 'inscribir con pago');
        $this->assertSame($antes, DB::table('pago')->count());
        $this->assertSame(0, $this->inscripciones('alumno_a2', 'curso_a2'));
    }
}
