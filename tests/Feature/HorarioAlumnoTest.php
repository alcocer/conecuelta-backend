<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Choques de horario del alumno: no se le puede inscribir (ni reactivar su
 * inscripción) en un curso que comparta día, con horas y fechas que se
 * enciman, con otro curso ACTIVO en el que tenga una inscripción ACTIVA.
 * Web y API, y el selector de Nueva inscripción.
 */
class HorarioAlumnoTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const CHOQUE = 'El alumno ya está inscrito en Pintura los lunes y miércoles de 16:00 a 18:00.';

    private Usuario $director;

    private CasaCultura $casa;

    private Alumno $alumno;

    private Curso $pintura;

    private Curso $danza;

    private Curso $musica;

    private Inscripcion $enPintura;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
        $maestro = $this->crearMaestro('maestroa', $this->casa);
        $otroMaestro = $this->crearMaestro('maestrob', $this->casa);
        $tutor = $this->crearTutor('Tutor', $this->casa);
        $this->alumno = $this->crearAlumno('Alumno', $this->casa, $tutor, 'AAAA000001HCSXXX01');

        // Pintura: lunes y miércoles de 16:00 a 18:00, de enero a junio.
        $this->pintura = $this->curso('Pintura', $maestro, ['LUNES', 'MIERCOLES'], '16:00', '18:00');
        // Danza: miércoles y viernes de 17:00 a 19:00 (choca el miércoles).
        $this->danza = $this->curso('Danza', $otroMaestro, ['MIERCOLES', 'VIERNES'], '17:00', '19:00');
        // Música: martes y jueves, a la misma hora que Pintura (otro día).
        $this->musica = $this->curso('Música', $otroMaestro, ['MARTES', 'JUEVES'], '16:00', '18:00');

        $this->enPintura = $this->crearInscripcion($this->alumno, $this->pintura, 'FOLIO-PINTURA');
        $this->enPintura->update(['estado' => 'ACTIVA']);
    }

    private function curso(string $nombre, $maestro, array $dias, string $inicio, string $fin): Curso
    {
        $curso = $this->crearCurso($nombre, $this->casa, $maestro);
        $curso->update(['hora_inicio' => $inicio, 'hora_fin' => $fin, 'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30']);
        $curso->guardarDias($dias);

        return $curso->fresh();
    }

    private function datos(Curso $curso): array
    {
        return ['id_alumno' => $this->alumno->id_alumno, 'id_curso' => $curso->id_curso, 'situacion_pago' => 'PAGO_COMPLETO'];
    }

    private function inscripcionesEn(Curso $curso): int
    {
        return Inscripcion::where('id_curso', $curso->id_curso)->count();
    }

    // ------------------------------------------------------ Al inscribir

    public function test_web_rechaza_inscribir_en_un_curso_que_choca(): void
    {
        $this->actingAs($this->director)->from('/inscripciones-nueva')
            ->post('/inscripciones', $this->datos($this->danza))
            ->assertRedirect('/inscripciones-nueva')
            ->assertSessionHasErrors(['id_curso' => self::CHOQUE]);

        $this->assertSame(0, $this->inscripcionesEn($this->danza));
    }

    public function test_api_rechaza_inscribir_en_un_curso_que_choca(): void
    {
        Sanctum::actingAs($this->director);

        $this->postJson('/api/inscripciones', $this->datos($this->danza))
            ->assertStatus(422)
            ->assertJsonPath('errors.id_curso.0', self::CHOQUE);

        $this->assertSame(0, $this->inscripcionesEn($this->danza));
    }

    public function test_el_mismo_horario_en_otro_dia_se_acepta_en_web_y_api(): void
    {
        $this->actingAs($this->director)->post('/inscripciones', $this->datos($this->musica))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->inscripcionesEn($this->musica));

        // En la API, con otro alumno inscrito también en Pintura.
        $otro = $this->crearAlumno('Otro', $this->casa, $this->crearTutor('Tutor 2', $this->casa), 'AAAA000002HCSXXX02');
        $this->crearInscripcion($otro, $this->pintura, 'FOLIO-OTRO')->update(['estado' => 'ACTIVA']);
        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', ['id_alumno' => $otro->id_alumno] + $this->datos($this->musica))->assertCreated();
        $this->assertSame(2, $this->inscripcionesEn($this->musica));
    }

    public function test_el_mismo_dia_y_hora_en_fechas_que_no_se_enciman_se_acepta(): void
    {
        $this->danza->update(['fecha_inicio' => '2027-07-05', 'fecha_fin' => '2027-12-10']);

        $this->actingAs($this->director)->post('/inscripciones', $this->datos($this->danza))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->inscripcionesEn($this->danza));
    }

    public function test_una_inscripcion_retirada_no_cuenta(): void
    {
        $this->enPintura->update(['estado' => 'RETIRADA']);

        $this->actingAs($this->director)->post('/inscripciones', $this->datos($this->danza))->assertSessionHasNoErrors();
        $this->assertSame(1, $this->inscripcionesEn($this->danza));
    }

    public function test_un_curso_que_no_esta_activo_no_cuenta(): void
    {
        $this->pintura->update(['estado' => 'FINALIZADO']);

        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', $this->datos($this->danza))->assertCreated();
    }

    // ------------------------------------------------------ Al reactivar

    public function test_web_y_api_rechazan_reactivar_una_inscripcion_que_choca(): void
    {
        // Se retiró de Pintura, se inscribió en Danza y luego se quiere volver a Pintura.
        $this->enPintura->update(['estado' => 'RETIRADA']);
        $this->crearInscripcion($this->alumno, $this->danza, 'FOLIO-DANZA')->update(['estado' => 'ACTIVA']);
        $mensaje = 'El alumno ya está inscrito en Danza los miércoles y viernes de 17:00 a 19:00.';

        $this->actingAs($this->director)->from("/inscripciones/{$this->enPintura->id_inscripcion}")
            ->put("/inscripciones/{$this->enPintura->id_inscripcion}", ['estado' => 'ACTIVA'])
            ->assertSessionHasErrors(['estado' => $mensaje]);
        $this->assertSame('RETIRADA', $this->enPintura->fresh()->estado);

        Sanctum::actingAs($this->director);
        $this->putJson("/api/inscripciones/{$this->enPintura->id_inscripcion}", ['estado' => 'ACTIVA'])
            ->assertStatus(422)
            ->assertJsonPath('errors.estado.0', $mensaje);
        $this->assertSame('RETIRADA', $this->enPintura->fresh()->estado);
    }

    public function test_reactivar_sin_choque_se_acepta(): void
    {
        $this->enPintura->update(['estado' => 'RETIRADA']);
        $this->crearInscripcion($this->alumno, $this->musica, 'FOLIO-MUSICA')->update(['estado' => 'ACTIVA']);

        $this->actingAs($this->director)
            ->put("/inscripciones/{$this->enPintura->id_inscripcion}", ['estado' => 'ACTIVA'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ACTIVA', $this->enPintura->fresh()->estado);
    }

    // ------------------------------------------------- Selector de cursos

    public function test_el_selector_marca_como_no_disponibles_los_cursos_que_chocan(): void
    {
        $pagina = $this->actingAs($this->director)->get('/inscripciones-nueva')->assertOk()
            ->assertSee('No disponible: choca con')
            ->assertSee('Los cursos que chocan con el horario del alumno aparecen como no disponibles.')
            ->getContent();

        preg_match('/const choques = (\{.*?\});/s', $pagina, $m);
        $choques = json_decode($m[1], true);

        // Para el alumno solo choca Danza, por Pintura; Música y el propio Pintura no.
        $this->assertSame([
            (string) $this->alumno->id_alumno => [(string) $this->danza->id_curso => 'Pintura los lunes y miércoles de 16:00 a 18:00'],
        ], $choques);
    }

    public function test_sin_choques_el_selector_no_marca_ninguno(): void
    {
        $this->enPintura->update(['estado' => 'RETIRADA']);

        $pagina = $this->actingAs($this->director)->get('/inscripciones-nueva')->assertOk()->getContent();
        $this->assertStringContainsString('const choques = {};', $pagina);
    }
}
