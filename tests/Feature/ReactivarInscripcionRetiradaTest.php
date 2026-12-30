<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Maestro;
use App\Models\Modificacion;
use App\Models\Pago;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\CupoCursoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Volver a inscribir a un alumno que se retiró del curso: en lugar de "ya
 * está inscrito" se ofrece reactivar su inscripción, con las reglas de una
 * inscripción nueva (curso activo, cupo y choque de horario). Conserva su
 * pago y queda en la bitácora. Web y API.
 */
class ReactivarInscripcionRetiradaTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const RETIRADO = 'Este alumno se retiró de este curso el 15/11/2026. Puedes reactivar su inscripción.';

    private const YA_INSCRITO = 'Este alumno ya está inscrito en este curso.';

    private CasaCultura $casa;

    private Usuario $director;

    private Maestro $maestro;

    private Tutor $tutor;

    private Curso $curso;

    private Alumno $alumno;

    private Inscripcion $retirada;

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
        $this->curso->update(['cupo_maximo' => 2, 'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30', 'hora_inicio' => '16:00', 'hora_fin' => '18:00']);
        $this->curso->guardarDias(['LUNES']);

        // Se retiró el 15 de noviembre de 2026.
        $this->alumno = $this->nuevoAlumno();
        $this->retirada = $this->crearInscripcion($this->alumno, $this->curso, 'FOLIO-RETIRADA');
        $this->retirada->update(['estado' => 'RETIRADA', 'fecha_retiro' => '2026-11-15']);
    }

    private function nuevoAlumno(): Alumno
    {
        $n = ++$this->alumnos;

        return $this->crearAlumno('Alumno'.$n, $this->casa, $this->tutor, sprintf('AAAA%06dHCSXXX%02d', $n, $n));
    }

    private function datos(?Alumno $alumno = null): array
    {
        return ['id_alumno' => ($alumno ?? $this->alumno)->id_alumno, 'id_curso' => $this->curso->id_curso, 'situacion_pago' => 'PAGO_COMPLETO'];
    }

    /** Llena el cupo de 2 con otros alumnos activos. */
    private function llenarCupo(): void
    {
        foreach ([1, 2] as $i) {
            $this->crearInscripcion($this->nuevoAlumno(), $this->curso, "FOLIO-LLENO-{$i}")->update(['estado' => 'ACTIVA']);
        }
    }

    // ------------------------------------------------------------- Web

    public function test_web_al_inscribir_a_un_alumno_retirado_ofrece_reactivar(): void
    {
        $this->actingAs($this->director)->from('/inscripciones-nueva')->post('/inscripciones', $this->datos())
            ->assertRedirect('/inscripciones-nueva')
            ->assertSessionHas('inscripcion_retirada', ['id' => $this->retirada->id_inscripcion, 'mensaje' => self::RETIRADO]);

        $this->actingAs($this->director)->get('/inscripciones-nueva')->assertOk()
            ->assertSee(self::RETIRADO)
            ->assertSee('Reactivar inscripción')
            ->assertSee(route('inscripciones.reactivar', $this->retirada->id_inscripcion), false)
            ->assertDontSee(self::YA_INSCRITO);

        // No se creó otra inscripción.
        $this->assertSame(1, Inscripcion::count());
    }

    public function test_web_reactivar_la_pone_activa_conserva_su_pago_y_queda_en_la_bitacora(): void
    {
        $this->crearPago($this->retirada, 500, 'REC-1');
        $this->retirada->update(['monto_pagado' => 500]);

        $this->actingAs($this->director)->post("/inscripciones/{$this->retirada->id_inscripcion}/reactivar")
            ->assertRedirect(route('inscripciones.show', $this->retirada->id_inscripcion))
            ->assertSessionHas('exito', 'Inscripción reactivada. Folio: FOLIO-RETIRADA');

        $inscripcion = $this->retirada->fresh();
        $this->assertSame('ACTIVA', $inscripcion->estado);
        $this->assertNull($inscripcion->fecha_retiro);
        $this->assertEquals(500, $inscripcion->monto_pagado);
        $this->assertSame(1, Pago::where('id_inscripcion', $inscripcion->id_inscripcion)->count());
        $this->assertTrue(Modificacion::where('accion', 'ACTUALIZAR')->where('entidad', 'Inscripcion')
            ->where('descripcion', 'like', 'Reactivó la inscripción del alumno Alumno1%Pintura (folio FOLIO-RETIRADA).')->exists());
    }

    public function test_web_reactivar_respeta_el_cupo(): void
    {
        $this->llenarCupo();

        $this->actingAs($this->director)->post("/inscripciones/{$this->retirada->id_inscripcion}/reactivar")
            ->assertRedirect(route('inscripciones.create'))
            ->assertSessionHasErrors(['estado' => CupoCursoService::mensajeLleno(2)])
            ->assertSessionHas('inscripcion_retirada.id', $this->retirada->id_inscripcion);
        $this->assertSame('RETIRADA', $this->retirada->fresh()->estado);

        // El aviso sigue a la vista, con el motivo.
        $this->actingAs($this->director)->get('/inscripciones-nueva')->assertOk()
            ->assertSee(self::RETIRADO)->assertSee(CupoCursoService::mensajeLleno(2));
    }

    public function test_reactivar_exige_curso_activo_y_respeta_el_choque_de_horario(): void
    {
        // Otro curso del alumno a la misma hora del lunes.
        $danza = $this->crearCurso('Danza', $this->casa, $this->crearMaestro('maestrob', $this->casa));
        $danza->update(['fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30', 'hora_inicio' => '17:00', 'hora_fin' => '19:00']);
        $danza->guardarDias(['LUNES']);
        $enDanza = $this->crearInscripcion($this->alumno, $danza, 'FOLIO-DANZA');
        $enDanza->update(['estado' => 'ACTIVA']);

        $this->actingAs($this->director)->post("/inscripciones/{$this->retirada->id_inscripcion}/reactivar")
            ->assertSessionHasErrors(['estado' => 'El alumno ya está inscrito en Danza los lunes de 17:00 a 19:00.']);

        $enDanza->update(['estado' => 'RETIRADA']);
        $this->curso->update(['estado' => 'FINALIZADO']);
        Sanctum::actingAs($this->director);
        $this->postJson("/api/inscripciones/{$this->retirada->id_inscripcion}/reactivar")->assertStatus(422)
            ->assertJsonPath('errors.estado.0', 'El curso Pintura no está activo; no se puede reactivar la inscripción.');
        $this->assertSame('RETIRADA', $this->retirada->fresh()->estado);
    }

    public function test_un_alumno_activo_o_que_completo_sigue_mostrando_ya_esta_inscrito(): void
    {
        foreach (['ACTIVA', 'COMPLETADA'] as $estado) {
            $this->retirada->update(['estado' => $estado]);

            $this->actingAs($this->director)->from('/inscripciones-nueva')->post('/inscripciones', $this->datos())
                ->assertRedirect('/inscripciones-nueva')
                ->assertSessionHas('error', self::YA_INSCRITO)
                ->assertSessionMissing('inscripcion_retirada');

            Sanctum::actingAs($this->director);
            $this->postJson('/api/inscripciones', $this->datos())->assertStatus(409)
                ->assertJsonPath('message', self::YA_INSCRITO)->assertJsonMissingPath('id_inscripcion');
        }

        // Una inscripción que no está retirada no se "reactiva".
        $this->postJson("/api/inscripciones/{$this->retirada->id_inscripcion}/reactivar")->assertStatus(422)
            ->assertJsonPath('errors.estado.0', 'Solo se puede reactivar una inscripción retirada.');
    }

    public function test_al_retirar_se_guarda_la_fecha_y_el_aviso_sin_fecha_para_retiros_viejos(): void
    {
        $otro = $this->nuevoAlumno();
        $inscripcion = $this->crearInscripcion($otro, $this->curso, 'FOLIO-OTRO');
        $inscripcion->update(['estado' => 'ACTIVA']);

        $this->actingAs($this->director)->put("/inscripciones/{$inscripcion->id_inscripcion}", ['estado' => 'RETIRADA'])->assertSessionHasNoErrors();
        $this->assertSame(today()->toDateString(), Carbon::parse($inscripcion->fresh()->fecha_retiro)->toDateString());

        // Una retirada vieja, sin fecha, avisa sin fecha.
        $this->retirada->update(['fecha_retiro' => null]);
        $this->actingAs($this->director)->post('/inscripciones', $this->datos())
            ->assertSessionHas('inscripcion_retirada.mensaje', 'Este alumno se retiró de este curso. Puedes reactivar su inscripción.');
    }

    // ------------------------------------------------------------- API

    public function test_api_responde_409_con_la_inscripcion_retirada_y_la_reactiva_respetando_el_cupo(): void
    {
        Sanctum::actingAs($this->director);

        $this->postJson('/api/inscripciones', $this->datos())->assertStatus(409)
            ->assertJsonPath('message', self::RETIRADO)
            ->assertJsonPath('id_inscripcion', $this->retirada->id_inscripcion);
        $this->assertSame(1, Inscripcion::count());

        // Con el cupo lleno no se reactiva.
        $this->llenarCupo();
        $this->postJson("/api/inscripciones/{$this->retirada->id_inscripcion}/reactivar")->assertStatus(422)
            ->assertJsonPath('errors.estado.0', CupoCursoService::mensajeLleno(2));
        $this->assertSame('RETIRADA', $this->retirada->fresh()->estado);

        // Con lugar sí, y queda en la bitácora.
        Inscripcion::where('numero_folio', 'FOLIO-LLENO-1')->update(['estado' => 'RETIRADA']);
        $this->postJson("/api/inscripciones/{$this->retirada->id_inscripcion}/reactivar")->assertOk()
            ->assertJsonPath('estado', 'ACTIVA')->assertJsonPath('fecha_retiro', null);
        $this->assertSame('ACTIVA', $this->retirada->fresh()->estado);
        $this->assertTrue(Modificacion::where('descripcion', 'like', 'Reactivó la inscripción%FOLIO-RETIRADA%')->exists());
    }

    public function test_un_director_de_otra_casa_no_reactiva(): void
    {
        $otraCasa = $this->crearCasa('Casa B');
        $ajeno = $this->crearDirector('directorb', $otraCasa)->usuario;

        $this->actingAs($ajeno)->post("/inscripciones/{$this->retirada->id_inscripcion}/reactivar")->assertForbidden();
        Sanctum::actingAs($ajeno);
        $this->postJson("/api/inscripciones/{$this->retirada->id_inscripcion}/reactivar")->assertForbidden();
        $this->assertSame('RETIRADA', $this->retirada->fresh()->estado);
    }
}
