<?php

namespace Tests\Feature\Recorrido;

use Illuminate\Support\Facades\DB;

/**
 * 2. Maestro: solo ve sus cursos y sus alumnos, y solo toma asistencia en sus
 * cursos. El maestro A1 da "Pintura Arandas" (alumnos Alma y Andres); la
 * maestra A2 da "Danza Arandas" (alumna Abril).
 */
class D01MaestroTest extends RecorridoTestCase
{
    public function test_solo_ve_sus_cursos_y_sus_alumnos(): void
    {
        $e = static::$e;
        $this->comoWeb('maestro_a');

        $this->get('/cursos')->assertOk()->assertSee('Pintura Arandas')->assertDontSee('Danza Arandas')->assertDontSee('Berriozabal');
        $this->get("/cursos/{$e['curso_a1']}")->assertOk();
        $this->assertBloqueado($this->get("/cursos/{$e['curso_a2']}"), 'curso de otro maestro de la misma casa');

        $this->get('/alumnos')->assertOk()->assertSee('Alma')->assertSee('Andres')->assertDontSee('Abril')->assertDontSee('Berriozabal');
        $this->get("/alumnos/{$e['alumno_a1']}")->assertOk();
        $this->assertBloqueado($this->get("/alumnos/{$e['alumno_a3']}"), 'alumno de otro curso');

        $this->get('/inscripciones')->assertOk()->assertSee('Alma')->assertSee('Andres')->assertDontSee('Abril')->assertDontSee('Berriozabal');
        $this->get('/pagos')->assertOk()->assertDontSee('Abril')->assertDontSee('Berriozabal');
        $this->get('/constancias')->assertOk()->assertDontSee('Berriozabal');

        $this->comoApi('maestro_a');
        $cursos = collect($this->getJson('/api/cursos')->assertOk()->json('data') ?? $this->getJson('/api/cursos')->json())->pluck('id_curso')->all();
        $this->assertSame([$e['curso_a1']], $cursos, 'la API solo debe devolver sus cursos');
        $this->getJson('/api/alumnos')->assertOk()->assertDontSee('Abril')->assertDontSee('Berriozabal');
        $this->assertBloqueado($this->getJson("/api/alumnos/{$e['alumno_a3']}"), 'API alumno de otro curso');
    }

    public function test_solo_toma_asistencia_en_sus_cursos(): void
    {
        $e = static::$e;
        $this->comoWeb('maestro_a');

        $this->get("/asistencia/tomar?id_curso={$e['curso_a1']}")->assertOk()->assertSee('Alma');
        $this->assertBloqueado($this->get("/asistencia/tomar?id_curso={$e['curso_a2']}"), 'tomar asistencia de otro curso');

        // En su curso sí guarda.
        $this->post('/asistencia', [
            'id_curso' => $e['curso_a1'], 'fecha_clase' => '2027-01-18',
            'inscripciones' => [$e['insc_a1'], $e['insc_a2']], 'presentes' => [$e['insc_a2']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('asistencia')->where('fecha_clase', '2027-01-18')->whereIn('id_inscripcion', [$e['insc_a1'], $e['insc_a2']])->count());

        $antes = DB::table('asistencia')->count();
        $this->assertBloqueado($this->post('/asistencia', [
            'id_curso' => $e['curso_a2'], 'fecha_clase' => '2027-02-08',
            'inscripciones' => [$e['insc_a3']], 'presentes' => [$e['insc_a3']],
        ]), 'guardar asistencia en curso ajeno');
        $this->assertBloqueado($this->post('/asistencia', [
            'id_curso' => $e['curso_a1'], 'fecha_clase' => '2027-02-08',
            'inscripciones' => [$e['insc_a1'], $e['insc_a3']], 'presentes' => [],
        ]), 'colar una inscripción de otro curso en su lista');

        $this->comoApi('maestro_a');
        $this->assertBloqueado($this->postJson('/api/asistencias', ['id_inscripcion' => $e['insc_a3'], 'fecha_clase' => '2027-02-09', 'presente' => true]), 'API asistencia de otro curso');
        $this->postJson('/api/asistencias', ['id_inscripcion' => $e['insc_a1'], 'fecha_clase' => '2027-02-09', 'presente' => true])->assertSuccessful();
        $this->assertSame($antes + 1, DB::table('asistencia')->count());
    }

    public function test_no_administra_cursos_ni_inscripciones(): void
    {
        $e = static::$e;
        $this->comoWeb('maestro_a');

        $this->assertBloqueado($this->put("/cursos/{$e['curso_a1']}", ['nombre_curso' => 'Cambiado', 'id_casa_cultura' => $e['casa_a'], 'id_maestro' => $e['maestro_a1'], 'periodo' => 'ENERO-JULIO', 'costo_inscripcion' => 1]), 'editar su curso');
        $this->assertBloqueado($this->post('/inscripciones', ['id_alumno' => $e['alumno_a3'], 'id_curso' => $e['curso_a1'], 'situacion_pago' => 'PAGO_COMPLETO']), 'inscribir');
        $this->assertBloqueado($this->post('/pagos', ['id_inscripcion' => $e['insc_a1'], 'fecha_pago' => '2027-01-20', 'monto' => 500, 'metodo_pago' => 'EFECTIVO']), 'registrar pago');
        $this->assertBloqueado($this->get('/tutores'), 'ver tutores');
        $this->assertBloqueado($this->get('/estadisticas'), 'ver estadísticas');
    }

    public function test_sus_documentos_si_y_los_de_otro_maestro_no(): void
    {
        $e = static::$e;
        $this->comoWeb('maestro_a');

        $this->get("/maestros/{$e['maestro_a1']}/documentos/ine_documento")->assertOk();
        $this->assertBloqueado($this->get("/maestros/{$e['maestro_a2']}/documentos/ine_documento"), 'INE de otro maestro de su misma casa');
        $this->assertBloqueado($this->get("/maestros/{$e['maestro_b1']}/documentos/ine_documento"), 'INE de un maestro de la otra casa');
    }
}
