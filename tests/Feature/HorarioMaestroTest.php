<?php

namespace Tests\Feature;

use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Maestro;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Días de clase como casillas (tabla curso_dia) y choques de horario: un
 * curso ACTIVO no puede coincidir con otro curso ACTIVO del mismo maestro
 * que comparta día, con horas y fechas que se enciman. Web y API.
 */
class HorarioMaestroTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const CHOQUE = 'El maestro ya tiene el curso Pintura los lunes y miércoles de 16:00 a 18:00.';

    private Usuario $director;

    private CasaCultura $casa;

    private Maestro $maestro;

    private Curso $pintura;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
        $this->maestro = $this->crearMaestro('maestroa', $this->casa);

        // Pintura: lunes y miércoles de 16:00 a 18:00, de enero a junio.
        $this->pintura = $this->crearCurso('Pintura', $this->casa, $this->maestro);
        $this->pintura->update(['hora_inicio' => '16:00', 'hora_fin' => '18:00', 'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30']);
        $this->pintura->guardarDias(['MIERCOLES', 'LUNES']);
    }

    private function datosCurso(array $cambios = []): array
    {
        return array_merge([
            'nombre_curso' => 'Danza', 'id_casa_cultura' => $this->casa->id_casa_cultura, 'id_maestro' => $this->maestro->id_maestro,
            'periodo' => 'ENERO-JULIO', 'costo_inscripcion' => 300, 'estado' => 'ACTIVO',
            'fecha_inicio' => '2027-02-01', 'fecha_fin' => '2027-05-31',
            'dias' => ['MIERCOLES', 'VIERNES'], 'hora_inicio' => '17:00', 'hora_fin' => '19:00',
        ], $cambios);
    }

    private function cursosDanza(): int
    {
        return Curso::where('nombre_curso', 'Danza')->count();
    }

    // ------------------------------------------------- Días como casillas

    public function test_los_dias_se_eligen_con_casillas_y_se_muestran_como_antes(): void
    {
        $this->actingAs($this->director)->get('/cursos-nuevo')->assertOk()
            ->assertDontSee('name="dias_clase"', false)
            ->assertSee('name="dias[]" value="LUNES"', false)->assertSee('name="dias[]" value="DOMINGO"', false)
            ->assertSee('Miércoles')->assertSee('Sábado');
        $this->assertSame(7, substr_count($this->actingAs($this->director)->get('/cursos-nuevo')->getContent(), 'name="dias[]"'));

        // Al editar aparecen marcados los que tiene.
        $edicion = $this->actingAs($this->director)->get("/cursos/{$this->pintura->id_curso}/editar")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="LUNES"[^>]*checked/', $edicion);
        $this->assertMatchesRegularExpression('/value="MIERCOLES"[^>]*checked/', $edicion);
        $this->assertDoesNotMatchRegularExpression('/value="MARTES"[^>]*checked/', $edicion);

        // Se guardan en orden y se muestran en la ficha y el comprobante.
        $this->actingAs($this->director)->post('/cursos', $this->datosCurso(['dias' => ['VIERNES', 'MARTES'], 'hora_inicio' => '10:00', 'hora_fin' => '12:00']))
            ->assertSessionHasNoErrors();
        $danza = Curso::where('nombre_curso', 'Danza')->sole();
        $this->assertSame(['MARTES', 'VIERNES'], $danza->dias);
        $this->assertSame('Martes, Viernes', $danza->dias_texto);
        $this->actingAs($this->director)->get("/cursos/{$danza->id_curso}")->assertOk()->assertSee('Martes, Viernes');
        $inscripcion = $this->crearInscripcion($this->crearAlumno('Alumno', $this->casa, $this->crearTutor('Tutor', $this->casa), 'GOMC800101HCSRRR09'), $danza, 'F-1');
        $html = view('inscripciones.comprobante', ['inscripcion' => $inscripcion->fresh(['alumno.usuario', 'curso.casaCultura', 'curso.maestro.usuario', 'pagos'])])->render();
        $this->assertStringContainsString('Martes, Viernes', $html);

        // Un curso activo no puede quedar sin días; uno finalizado sí. Un día inválido se rechaza.
        $this->actingAs($this->director)->put("/cursos/{$danza->id_curso}", Arr::except($this->datosCurso(), 'dias'))
            ->assertSessionHasErrors(['dias' => 'Elige al menos un día de clase.']);
        $this->assertSame(['MARTES', 'VIERNES'], $danza->fresh()->dias);
        $this->actingAs($this->director)->put("/cursos/{$danza->id_curso}", Arr::except($this->datosCurso(['estado' => 'FINALIZADO']), 'dias'))->assertSessionHasNoErrors();
        $this->assertSame([], $danza->fresh()->dias);
        $danza->update(['estado' => 'ACTIVO']);
        $this->actingAs($this->director)->put("/cursos/{$danza->id_curso}", $this->datosCurso(['dias' => ['FERIADO']]))->assertSessionHasErrors('dias.0');

        // API: "dias" entra y sale como lista; el texto anterior no se devuelve.
        Sanctum::actingAs($this->director);
        $this->getJson("/api/cursos/{$this->pintura->id_curso}")->assertOk()
            ->assertJsonPath('dias', ['LUNES', 'MIERCOLES'])->assertJsonMissingPath('dias_clase')->assertJsonMissingPath('dias_de_clase');
        $this->putJson("/api/cursos/{$danza->id_curso}", ['dias' => ['SABADO', 'DOMINGO']])->assertOk()->assertJsonPath('dias', ['SABADO', 'DOMINGO']);
        // Un cambio parcial sin "dias" los conserva.
        $this->putJson("/api/cursos/{$danza->id_curso}", ['cupo_maximo' => 10])->assertOk()->assertJsonPath('dias', ['SABADO', 'DOMINGO']);
    }

    // ------------------------------------------------- Choques

    public function test_un_choque_de_horario_se_rechaza_en_web_y_api(): void
    {
        // Miércoles 17:00-19:00 contra miércoles 16:00-18:00, en fechas que se enciman.
        $this->actingAs($this->director)->from('/cursos-nuevo')->post('/cursos', $this->datosCurso())
            ->assertRedirect('/cursos-nuevo')->assertSessionHasErrors(['id_maestro' => self::CHOQUE]);
        $this->assertSame(0, $this->cursosDanza());

        // Un curso que cubre por completo al otro también choca.
        $this->actingAs($this->director)->post('/cursos', $this->datosCurso(['dias' => ['LUNES'], 'hora_inicio' => '15:00', 'hora_fin' => '20:00']))
            ->assertSessionHasErrors(['id_maestro' => self::CHOQUE]);

        Sanctum::actingAs($this->director);
        $this->postJson('/api/cursos', $this->datosCurso())->assertStatus(422)->assertJsonPath('errors.id_maestro.0', self::CHOQUE);
        // Sin fechas ya no se puede saltar la revisión: un curso activo las necesita.
        $this->postJson('/api/cursos', $this->datosCurso(['fecha_inicio' => null, 'fecha_fin' => null]))->assertStatus(422)
            ->assertJsonPath('errors.fecha_inicio.0', 'Un curso activo necesita su fecha de inicio.')
            ->assertJsonPath('errors.fecha_fin.0', 'Un curso activo necesita su fecha de fin.');
        $this->assertSame(0, $this->cursosDanza());
    }

    public function test_el_mismo_horario_en_otro_dia_u_otras_fechas_se_acepta(): void
    {
        // Mismo horario que Pintura, pero martes y jueves.
        $this->actingAs($this->director)->post('/cursos', $this->datosCurso(['dias' => ['MARTES', 'JUEVES'], 'hora_inicio' => '16:00', 'hora_fin' => '18:00']))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $this->cursosDanza());

        Sanctum::actingAs($this->director);
        // Mismo día, pero empieza cuando el otro termina.
        $this->postJson('/api/cursos', $this->datosCurso(['nombre_curso' => 'Teatro', 'dias' => ['LUNES'], 'hora_inicio' => '18:00', 'hora_fin' => '20:00']))->assertCreated();
        // Mismo día y horario, pero después de que Pintura termina.
        $this->postJson('/api/cursos', $this->datosCurso(['nombre_curso' => 'Guitarra', 'dias' => ['LUNES'], 'hora_inicio' => '16:00', 'hora_fin' => '18:00', 'fecha_inicio' => '2027-07-01', 'fecha_fin' => '2027-08-31']))->assertCreated();
        // Mismo día y horario con otro maestro.
        $otro = $this->crearMaestro('maestrob', $this->casa);
        $this->postJson('/api/cursos', $this->datosCurso(['nombre_curso' => 'Canto', 'id_maestro' => $otro->id_maestro, 'dias' => ['LUNES'], 'hora_inicio' => '16:00', 'hora_fin' => '18:00']))->assertCreated();
        $this->assertSame(5, Curso::count());
    }

    public function test_un_curso_finalizado_o_cancelado_no_cuenta(): void
    {
        $this->pintura->update(['estado' => 'FINALIZADO']);
        $this->actingAs($this->director)->post('/cursos', $this->datosCurso())->assertSessionHasNoErrors();
        $this->assertSame(1, $this->cursosDanza());

        // Un curso nuevo que no está ACTIVO tampoco se revisa.
        $this->pintura->update(['estado' => 'ACTIVO']);
        Sanctum::actingAs($this->director);
        $this->postJson('/api/cursos', $this->datosCurso(['nombre_curso' => 'Teatro', 'dias' => ['LUNES'], 'hora_inicio' => '16:00', 'hora_fin' => '18:00', 'estado' => 'CANCELADO']))->assertCreated();
    }

    public function test_al_editar_se_revisa_el_choque_sin_contar_al_propio_curso(): void
    {
        // Editar Pintura no choca consigo mismo.
        $this->actingAs($this->director)->put("/cursos/{$this->pintura->id_curso}", $this->datosCurso([
            'nombre_curso' => 'Pintura', 'dias' => ['LUNES', 'MIERCOLES'], 'hora_inicio' => '16:00', 'hora_fin' => '18:00',
            'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30', 'cupo_maximo' => 20,
        ]))->assertSessionHasNoErrors();

        // Danza el viernes no choca; moverla al miércoles sí.
        $this->actingAs($this->director)->post('/cursos', $this->datosCurso(['dias' => ['VIERNES']]))->assertSessionHasNoErrors();
        $danza = Curso::where('nombre_curso', 'Danza')->sole();
        $this->actingAs($this->director)->put("/cursos/{$danza->id_curso}", $this->datosCurso(['dias' => ['MIERCOLES']]))
            ->assertSessionHasErrors(['id_maestro' => self::CHOQUE]);
        $this->assertSame(['VIERNES'], $danza->fresh()->dias);

        // API: con un cambio parcial (solo los días o solo la hora) se revisa con lo que ya tiene.
        Sanctum::actingAs($this->director);
        $this->putJson("/api/cursos/{$danza->id_curso}", ['dias' => ['LUNES']])->assertStatus(422)->assertJsonPath('errors.id_maestro.0', self::CHOQUE);
        $this->putJson("/api/cursos/{$danza->id_curso}", ['hora_inicio' => '20:00', 'hora_fin' => '21:00'])->assertOk();
        $this->putJson("/api/cursos/{$danza->id_curso}", ['dias' => ['LUNES']])->assertOk();
        $this->putJson("/api/cursos/{$danza->id_curso}", ['hora_inicio' => '17:30'])->assertStatus(422);
        $this->assertSame('20:00', substr($danza->fresh()->hora_inicio, 0, 5));

        // Reactivar un curso que choca se rechaza.
        $danza->update(['estado' => 'FINALIZADO', 'hora_inicio' => '16:00', 'hora_fin' => '18:00']);
        $this->putJson("/api/cursos/{$danza->id_curso}", ['estado' => 'ACTIVO'])->assertStatus(422)->assertJsonPath('errors.id_maestro.0', self::CHOQUE);
        $this->assertSame('FINALIZADO', $danza->fresh()->estado);
    }
}
