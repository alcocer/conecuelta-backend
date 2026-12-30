<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Maestro;
use App\Models\Pago;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\AccesoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Fase 1: una casa de cultura no ve ni toca datos de otra, ni en listados ni
 * en buscadores ni abriendo la URL con el id, en la web y en la API.
 */
class AislamientoEntreCasasTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const CURP_A = 'AAAA000101HCSXXXA1';

    private const CURP_B = 'BABB000101MCSXXXB2';

    private const CURP_TUTOR_B = 'TATT000101HCSXXXT3';

    private Usuario $directorA;

    private Tutor $tutorA;

    private Alumno $alumnoA;

    private Tutor $tutorB;

    private Alumno $alumnoB;

    private Curso $cursoA;

    private Curso $cursoB;

    private Maestro $maestroB;

    private Inscripcion $inscripcionB;

    private Pago $pagoB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $casaA = $this->crearCasa('Casa A');
        $casaB = $this->crearCasa('Casa B');

        $this->directorA = $this->crearDirector('directora', $casaA)->usuario;
        $this->crearDirector('directorb', $casaB);

        // Casa A
        $maestroA = $this->crearMaestro('maestroa', $casaA);
        $this->tutorA = $this->crearTutor('TutorDeA', $casaA);
        $this->alumnoA = $this->crearAlumno('AlumnoDeA', $casaA, $this->tutorA, self::CURP_A);
        $this->cursoA = $this->crearCurso('Taller de A', $casaA, $maestroA);
        $inscripcionA = $this->crearInscripcion($this->alumnoA, $this->cursoA, 'FOLIO-A-0001');
        $this->crearPago($inscripcionA, 500, 'REC-A-0001');

        // Casa B
        $this->maestroB = $this->crearMaestro('maestrob', $casaB);
        $this->tutorB = $this->crearTutor('TutorDeB', $casaB, self::CURP_TUTOR_B);
        $this->alumnoB = $this->crearAlumno('AlumnoDeB', $casaB, $this->tutorB, self::CURP_B);
        $this->cursoB = $this->crearCurso('Taller de B', $casaB, $this->maestroB, 999);
        $this->inscripcionB = $this->crearInscripcion($this->alumnoB, $this->cursoB, 'FOLIO-B-0001');
        $this->pagoB = $this->crearPago($this->inscripcionB, 999, 'REC-B-0001');
    }

    // ------------------------------------------------------------------ web

    public function test_web_los_listados_solo_muestran_datos_de_la_propia_casa(): void
    {
        $this->actingAs($this->directorA);

        $this->get('/tutores')->assertOk()->assertSee('TutorDeA')->assertDontSee('TutorDeB');
        $this->get('/alumnos')->assertOk()->assertSee('AlumnoDeA')->assertDontSee('AlumnoDeB');
        $this->get('/cursos')->assertOk()->assertSee('Taller de A')->assertDontSee('Taller de B');
        $this->get('/inscripciones')->assertOk()->assertSee('Taller de A')->assertDontSee('Taller de B')->assertDontSee('AlumnoDeB');
        $this->get('/pagos')->assertOk()->assertSee('Taller de A')->assertDontSee('Taller de B')->assertDontSee('AlumnoDeB');
        $this->get('/maestros')->assertOk()->assertSee('Maestroa')->assertDontSee('Maestrob');
        $this->get('/casas-cultura')->assertOk()->assertSee('Casa A')->assertDontSee('Casa B');
    }

    public function test_web_abrir_por_url_un_registro_de_otra_casa_responde_403(): void
    {
        $this->actingAs($this->directorA);

        $this->get("/tutores/{$this->tutorB->id_tutor}")->assertForbidden();
        $this->get("/tutores/{$this->tutorB->id_tutor}/edit")->assertForbidden();
        $this->put("/tutores/{$this->tutorB->id_tutor}", ['nombre' => 'Cambiado', 'apellido_paterno' => 'X'])->assertForbidden();
        $this->delete("/tutores/{$this->tutorB->id_tutor}")->assertForbidden();
        $this->get("/alumnos/{$this->alumnoB->id_alumno}")->assertForbidden();
        $this->get("/alumnos/{$this->alumnoB->id_alumno}/editar")->assertForbidden();
        $this->delete("/alumnos/{$this->alumnoB->id_alumno}")->assertForbidden();
        $this->get("/cursos/{$this->cursoB->id_curso}")->assertForbidden();
        $this->get("/inscripciones/{$this->inscripcionB->id_inscripcion}")->assertForbidden();
        $this->get("/inscripciones/{$this->inscripcionB->id_inscripcion}/comprobante")->assertForbidden();
        $this->delete("/pagos/{$this->pagoB->id_pago}")->assertForbidden();
        $this->get("/maestros/{$this->maestroB->id_maestro}")->assertForbidden();
        $this->get("/casas-cultura/{$this->cursoB->id_casa_cultura}")->assertForbidden();

        $this->assertSame('TutorDeB', $this->tutorB->fresh()->nombre);
        $this->assertNotNull(Alumno::find($this->alumnoB->id_alumno));
    }

    public function test_web_la_ficha_del_tutor_muestra_sus_alumnos_de_la_propia_casa(): void
    {
        $this->actingAs($this->directorA)->get("/tutores/{$this->tutorA->id_tutor}")
            ->assertOk()
            ->assertSee('AlumnoDeA');
    }

    public function test_web_el_buscador_de_alumnos_no_encuentra_alumnos_de_otra_casa(): void
    {
        $this->actingAs($this->directorA)
            ->get('/tutores/buscar-alumno?q=AlumnoDe')
            ->assertOk()->assertSee('AlumnoDeA')->assertDontSee('AlumnoDeB');

        // Tampoco buscando directamente por el CURP del alumno de la otra casa.
        $this->get('/tutores/buscar-alumno?q='.self::CURP_B)->assertOk()->assertDontSee('AlumnoDeB');
    }

    public function test_web_los_selects_de_formularios_solo_ofrecen_datos_de_la_propia_casa(): void
    {
        $this->actingAs($this->directorA);

        $this->get('/alumnos-nuevo')->assertOk()->assertSee('TutorDeA')->assertDontSee('TutorDeB');
        $this->get('/inscripciones-nueva')->assertOk()->assertSee('AlumnoDeA')->assertDontSee('AlumnoDeB')->assertDontSee('Taller de B');
    }

    public function test_web_no_se_puede_inscribir_a_un_alumno_de_otra_casa(): void
    {
        $this->actingAs($this->directorA)->post('/inscripciones', [
            'id_alumno' => $this->alumnoB->id_alumno,
            'id_curso' => $this->cursoA->id_curso,
            'fecha_inscripcion' => '2026-02-01',
            'situacion_pago' => 'PAGO_COMPLETO',
        ])->assertForbidden();

        $this->assertSame(0, Inscripcion::where('id_alumno', $this->alumnoB->id_alumno)->where('id_curso', $this->cursoA->id_curso)->count());
    }

    public function test_web_el_director_registra_tutores_y_alumnos_en_su_propia_casa(): void
    {
        $this->actingAs($this->directorA);

        // Aunque mande la casa B, el tutor queda en la casa A.
        $this->post('/tutores', [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Tutor', 'email' => 'nuevo.tutor@prueba.test', 'id_casa_cultura' => $this->cursoB->id_casa_cultura,
        ])->assertRedirect('/tutores');
        $this->assertSame($this->tutorA->id_casa_cultura, Tutor::where('nombre', 'Nuevo')->value('id_casa_cultura'));

        $this->post('/alumnos', [
            'nombre' => 'Nueva', 'apellido_paterno' => 'Alumna', 'curp' => 'NANN000101MCSXXXN4', 'id_tutor' => $this->tutorA->id_tutor,
            'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => '0', 'tiene_alergia' => '0', 
        ])->assertRedirect('/alumnos');
        $this->assertSame($this->alumnoA->id_casa_cultura, Alumno::where('curp', 'NANN000101MCSXXXN4')->value('id_casa_cultura'));
    }

    public function test_web_un_alumno_no_puede_tener_un_tutor_de_otra_casa(): void
    {
        $this->actingAs($this->directorA)->from('/alumnos-nuevo')->post('/alumnos', [
            'nombre' => 'Nueva', 'apellido_paterno' => 'Alumna', 'curp' => 'NANN000101MCSXXXN4', 'id_tutor' => $this->tutorB->id_tutor,
        ])->assertSessionHasErrors(['id_tutor' => 'El tutor seleccionado no pertenece a esta casa de cultura.']);
    }

    public function test_web_un_curp_de_otra_casa_se_rechaza_sin_mostrar_datos(): void
    {
        $this->actingAs($this->directorA);

        $respuesta = $this->from('/alumnos-nuevo')->post('/alumnos', [
            'nombre' => 'Nueva', 'apellido_paterno' => 'Alumna', 'curp' => strtolower(self::CURP_B), 'id_tutor' => $this->tutorA->id_tutor,
        ]);
        $respuesta->assertSessionHasErrors(['curp' => AccesoService::MENSAJE_CURP_OTRA_CASA]);
        $this->followRedirects($respuesta)->assertDontSee('AlumnoDeB');

        $this->from('/tutores/create')->post('/tutores', [
            'nombre' => 'Otro', 'apellido_paterno' => 'Tutor', 'curp' => self::CURP_TUTOR_B,
        ])->assertSessionHasErrors(['curp' => AccesoService::MENSAJE_CURP_OTRA_CASA]);
    }

    public function test_web_el_maestro_solo_ve_los_alumnos_de_sus_cursos(): void
    {
        $casaA = $this->cursoA->casaCultura;
        $maestroA = $this->cursoA->maestro;
        $otroTutor = $this->crearTutor('OtroTutor', $casaA);
        $this->crearAlumno('SinCursoDelMaestro', $casaA, $otroTutor, 'SASS000101HCSXXXS5');

        $this->actingAs($maestroA->usuario)
            ->get('/alumnos')
            ->assertOk()->assertSee('AlumnoDeA')->assertDontSee('SinCursoDelMaestro')->assertDontSee('AlumnoDeB');

        $this->get("/alumnos/{$this->alumnoB->id_alumno}")->assertForbidden();
    }

    // ------------------------------------------------------------------ API

    public function test_api_los_listados_solo_devuelven_datos_de_la_propia_casa(): void
    {
        Sanctum::actingAs($this->directorA);

        $this->getJson('/api/tutores')->assertOk()->assertJsonFragment(['nombre' => 'TutorDeA'])->assertJsonMissing(['nombre' => 'TutorDeB']);
        $this->getJson('/api/alumnos')->assertOk()->assertJsonFragment(['curp' => self::CURP_A])->assertJsonMissing(['curp' => self::CURP_B]);
        $this->getJson('/api/cursos')->assertOk()->assertJsonFragment(['nombre_curso' => 'Taller de A'])->assertJsonMissing(['nombre_curso' => 'Taller de B']);
        $this->getJson('/api/inscripciones')->assertOk()->assertJsonFragment(['numero_folio' => 'FOLIO-A-0001'])->assertJsonMissing(['numero_folio' => 'FOLIO-B-0001']);
        $this->getJson('/api/pagos')->assertOk()->assertJsonFragment(['numero_recibo' => 'REC-A-0001'])->assertJsonMissing(['numero_recibo' => 'REC-B-0001']);
        $this->getJson('/api/maestros')->assertOk()->assertJsonMissing(['id_maestro' => $this->maestroB->id_maestro]);
        $this->getJson('/api/casas-cultura')->assertOk()->assertJsonFragment(['nombre' => 'Casa A'])->assertJsonMissing(['nombre' => 'Casa B']);
    }

    public function test_api_abrir_por_url_un_registro_de_otra_casa_responde_403(): void
    {
        Sanctum::actingAs($this->directorA);

        $this->getJson("/api/tutores/{$this->tutorB->id_tutor}")->assertForbidden();
        $this->putJson("/api/tutores/{$this->tutorB->id_tutor}", ['nombre' => 'Cambiado', 'apellido_paterno' => 'X'])->assertForbidden();
        $this->deleteJson("/api/tutores/{$this->tutorB->id_tutor}")->assertForbidden();
        $this->getJson("/api/alumnos/{$this->alumnoB->id_alumno}")->assertForbidden();
        $this->putJson("/api/alumnos/{$this->alumnoB->id_alumno}", ['curp' => self::CURP_B, 'nombre' => 'Cambiado'])->assertForbidden();
        $this->getJson("/api/cursos/{$this->cursoB->id_curso}")->assertForbidden();
        $this->getJson("/api/inscripciones/{$this->inscripcionB->id_inscripcion}")->assertForbidden();
        $this->getJson("/api/pagos/{$this->pagoB->id_pago}")->assertForbidden();
        $this->getJson("/api/maestros/{$this->maestroB->id_maestro}")->assertForbidden();
        $this->getJson("/api/casas-cultura/{$this->cursoB->id_casa_cultura}")->assertForbidden();

        $this->assertSame('TutorDeB', $this->tutorB->fresh()->nombre);
    }

    public function test_api_no_se_puede_inscribir_a_un_alumno_de_otra_casa(): void
    {
        Sanctum::actingAs($this->directorA);

        $this->postJson('/api/inscripciones', [
            'id_alumno' => $this->alumnoB->id_alumno,
            'id_curso' => $this->cursoA->id_curso,
            'fecha_inscripcion' => '2026-02-01',
        ])->assertForbidden();
    }

    public function test_api_un_curp_de_otra_casa_se_rechaza_sin_mostrar_datos(): void
    {
        Sanctum::actingAs($this->directorA);

        $this->postJson('/api/tutores', ['nombre' => 'Otro', 'apellido_paterno' => 'Tutor', 'curp' => self::CURP_TUTOR_B])
            ->assertStatus(422)
            ->assertJsonPath('errors.curp.0', AccesoService::MENSAJE_CURP_OTRA_CASA)
            ->assertJsonMissing(['nombre' => 'TutorDeB']);

        $this->postJson('/api/alumnos', [
            'nombre' => 'Nueva', 'apellido_paterno' => 'Alumna', 'curp' => self::CURP_B, 'id_tutor' => $this->tutorA->id_tutor,
        ])->assertStatus(422)->assertJsonPath('errors.curp.0', AccesoService::MENSAJE_CURP_OTRA_CASA);
    }

    public function test_api_el_director_registra_alumnos_en_su_propia_casa(): void
    {
        Sanctum::actingAs($this->directorA);

        $this->postJson('/api/alumnos', [
            'nombre' => 'Nueva', 'apellido_paterno' => 'Alumna', 'curp' => 'NANN000101MCSXXXN4',
            'id_tutor' => $this->tutorA->id_tutor, 'id_casa_cultura' => $this->cursoB->id_casa_cultura,
            'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => false, 'tiene_alergia' => false,
        ])->assertCreated()->assertJsonPath('id_casa_cultura', $this->alumnoA->id_casa_cultura);
    }
}
