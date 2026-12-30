<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Maestro;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\CupoCursoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * El cupo máximo de cada curso se respeta al inscribir y al reactivar una
 * inscripción, en web y API. Solo cuentan las inscripciones ACTIVAS y un
 * cupo vacío no limita. El cupo no se puede bajar por debajo de los
 * inscritos activos.
 */
class CupoMaximoCursoTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private CasaCultura $casa;

    private Usuario $director;

    private Maestro $maestro;

    private Tutor $tutor;

    private Curso $curso;

    private int $alumnos = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
        $this->maestro = $this->crearMaestro('maestroa', $this->casa);
        $this->tutor = $this->crearTutor('Tutor', $this->casa);
        $this->curso = $this->crearCurso('Pintura', $this->casa, $this->maestro);
        $this->curso->update(['cupo_maximo' => 20, 'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30', 'hora_inicio' => '16:00', 'hora_fin' => '18:00']);
        $this->curso->guardarDias(['LUNES']);
    }

    private function nuevoAlumno(): Alumno
    {
        $n = ++$this->alumnos;

        return $this->crearAlumno('Alumno'.$n, $this->casa, $this->tutor, sprintf('AAAA%06dHCSXXX%02d', $n, $n % 100));
    }

    /** Llena el curso con $cuantas inscripciones en el estado indicado. */
    private function inscribir(Curso $curso, int $cuantas, string $estado = 'ACTIVA'): void
    {
        for ($i = 0; $i < $cuantas; $i++) {
            $inscripcion = $this->crearInscripcion($this->nuevoAlumno(), $curso, 'FOLIO-'.$curso->id_curso.'-'.$this->alumnos);
            $inscripcion->update(['estado' => $estado]);
        }
    }

    private function datos(Alumno $alumno, ?Curso $curso = null): array
    {
        return ['id_alumno' => $alumno->id_alumno, 'id_curso' => ($curso ?? $this->curso)->id_curso, 'situacion_pago' => 'PAGO_COMPLETO'];
    }

    // ------------------------------------------- La 21 de un cupo de 20

    public function test_web_la_inscripcion_21_de_un_curso_con_cupo_20_se_rechaza(): void
    {
        $this->inscribir($this->curso, 19);

        // La 20 sí cabe.
        $this->actingAs($this->director)->post('/inscripciones', $this->datos($this->nuevoAlumno()))->assertSessionHasNoErrors();
        $this->assertSame(20, Inscripcion::where('estado', 'ACTIVA')->count());

        // La 21 no.
        $this->actingAs($this->director)->from('/inscripciones-nueva')
            ->post('/inscripciones', $this->datos($this->nuevoAlumno()))
            ->assertRedirect('/inscripciones-nueva')
            ->assertSessionHasErrors(['id_curso' => 'Este taller ya alcanzó su cupo máximo de 20 alumnos.']);
        $this->assertSame(20, Inscripcion::count());
    }

    public function test_api_la_inscripcion_21_de_un_curso_con_cupo_20_se_rechaza(): void
    {
        $this->inscribir($this->curso, 20);
        Sanctum::actingAs($this->director);

        $this->postJson('/api/inscripciones', $this->datos($this->nuevoAlumno()))
            ->assertStatus(422)
            ->assertJsonPath('errors.id_curso.0', CupoCursoService::mensajeLleno(20));
        $this->assertSame(20, Inscripcion::count());
    }

    // ------------------------------------------- Qué cuenta y qué no

    public function test_las_retiradas_y_completadas_no_cuentan(): void
    {
        $this->inscribir($this->curso, 18);
        $this->inscribir($this->curso, 3, 'RETIRADA');
        $this->inscribir($this->curso, 2, 'COMPLETADA');

        $this->actingAs($this->director)->post('/inscripciones', $this->datos($this->nuevoAlumno()))->assertSessionHasNoErrors();
        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', $this->datos($this->nuevoAlumno()))->assertCreated();

        $this->assertSame(20, Inscripcion::where('estado', 'ACTIVA')->count());
    }

    public function test_un_curso_sin_cupo_no_tiene_limite(): void
    {
        $libre = $this->crearCurso('Teatro', $this->casa, $this->maestro);
        $this->assertNull($libre->fresh()->cupo_maximo);
        $this->inscribir($libre, 25);

        $this->actingAs($this->director)->post('/inscripciones', $this->datos($this->nuevoAlumno(), $libre))->assertSessionHasNoErrors();
        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', $this->datos($this->nuevoAlumno(), $libre))->assertCreated();

        $this->assertSame(27, Inscripcion::where('id_curso', $libre->id_curso)->count());
    }

    // ------------------------------------------- Reactivar

    public function test_reactivar_una_retirada_revisa_el_cupo(): void
    {
        $this->inscribir($this->curso, 20);
        $this->inscribir($this->curso, 1, 'RETIRADA');
        $retirada = Inscripcion::where('estado', 'RETIRADA')->sole();

        $this->actingAs($this->director)->from("/inscripciones/{$retirada->id_inscripcion}")
            ->put("/inscripciones/{$retirada->id_inscripcion}", ['estado' => 'ACTIVA'])
            ->assertSessionHasErrors(['estado' => CupoCursoService::mensajeLleno(20)]);

        Sanctum::actingAs($this->director);
        $this->putJson("/api/inscripciones/{$retirada->id_inscripcion}", ['estado' => 'ACTIVA'])
            ->assertStatus(422)->assertJsonPath('errors.estado.0', CupoCursoService::mensajeLleno(20));
        $this->assertSame('RETIRADA', $retirada->fresh()->estado);

        // Si alguien se retira, ya hay lugar para reactivarla.
        Inscripcion::where('estado', 'ACTIVA')->first()->update(['estado' => 'RETIRADA']);
        $this->putJson("/api/inscripciones/{$retirada->id_inscripcion}", ['estado' => 'ACTIVA'])->assertOk();
        $this->assertSame('ACTIVA', $retirada->fresh()->estado);

        // Cambiar otra cosa de una inscripción activa en un curso lleno sí se permite.
        $this->putJson("/api/inscripciones/{$retirada->id_inscripcion}", ['estado' => 'ACTIVA', 'situacion_pago' => 'BECADO'])->assertOk();
    }

    // ------------------------------------------- Editar el cupo

    public function test_no_se_puede_bajar_el_cupo_por_debajo_de_los_inscritos(): void
    {
        $this->inscribir($this->curso, 12);
        $this->inscribir($this->curso, 4, 'RETIRADA');

        $datos = [
            'nombre_curso' => 'Pintura', 'id_casa_cultura' => $this->casa->id_casa_cultura, 'id_maestro' => $this->maestro->id_maestro,
            'periodo' => 'ENERO-JULIO', 'costo_inscripcion' => 500, 'estado' => 'ACTIVO',
            'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30', 'dias' => ['LUNES'], 'hora_inicio' => '16:00', 'hora_fin' => '18:00',
        ];
        $this->actingAs($this->director)->from("/cursos/{$this->curso->id_curso}/editar")
            ->put("/cursos/{$this->curso->id_curso}", $datos + ['cupo_maximo' => 10])
            ->assertSessionHasErrors(['cupo_maximo' => 'Ya hay 12 alumnos inscritos; el cupo no puede ser menor.']);

        Sanctum::actingAs($this->director);
        $this->putJson("/api/cursos/{$this->curso->id_curso}", ['cupo_maximo' => 11])
            ->assertStatus(422)->assertJsonPath('errors.cupo_maximo.0', CupoCursoService::mensajeCupoMenor(12));
        $this->assertSame(20, (int) $this->curso->fresh()->cupo_maximo);

        // Igual a los inscritos, mayor o sin límite: sí.
        $this->actingAs($this->director)->put("/cursos/{$this->curso->id_curso}", $datos + ['cupo_maximo' => 12])->assertSessionHasNoErrors();
        $this->assertSame(12, (int) $this->curso->fresh()->cupo_maximo);
        $this->putJson("/api/cursos/{$this->curso->id_curso}", ['cupo_maximo' => 30])->assertOk();
        $this->putJson("/api/cursos/{$this->curso->id_curso}", ['cupo_maximo' => null])->assertOk();
        $this->assertNull($this->curso->fresh()->cupo_maximo);
    }

    // ------------------------------------------- Lo que se ve

    public function test_el_formulario_muestra_lugares_y_oculta_los_cursos_llenos(): void
    {
        $lleno = $this->crearCurso('Escultura', $this->casa, $this->maestro);
        $lleno->update(['cupo_maximo' => 2]);
        $this->inscribir($lleno, 2);
        $this->inscribir($this->curso, 17);
        $this->crearCurso('Teatro', $this->casa, $this->maestro);

        $this->actingAs($this->director)->get('/inscripciones-nueva')->assertOk()
            ->assertSee('Pintura — 3 lugares disponibles')
            ->assertSee('Teatro — sin límite de cupo')
            ->assertDontSee('Escultura');

        $this->actingAs($this->director)->get('/cursos')->assertOk()
            ->assertSee('Inscritos / cupo')->assertSee('17 / 20')->assertSee('2 / 2')->assertSee('0 / sin límite');
        $this->actingAs($this->director)->get("/cursos/{$this->curso->id_curso}")->assertOk()->assertSee('17 / 20');
    }
}
