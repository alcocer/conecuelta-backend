<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Constancia;
use App\Models\Director;
use App\Models\Maestro;
use App\Models\Pago;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\RegistroModificacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Historial de cada persona en su ficha (y en PDF y API): lo ven el general,
 * los administradores con el área "Historial de cambios" y el director solo
 * para maestros, tutores y alumnos de su casa. Sigue visible tras la baja.
 */
class HistorialPersonaTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private Usuario $general;

    private CasaCultura $casa;

    private Director $director;

    private Maestro $maestro;

    private Tutor $tutor;

    private Alumno $alumno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->general = $this->crearAdministrador('general', general: true);
        $this->casa = $this->crearCasa('Casa Centro');
        $this->director = $this->crearDirector('directora', $this->casa);
        $this->maestro = $this->crearMaestro('maestro', $this->casa);
        $this->tutor = $this->crearTutor('TutorUno', $this->casa);
        $this->alumno = $this->crearAlumno('AlumnoUno', $this->casa, $this->tutor, 'AAAA000101HCSXXXA1');

        // Lo que hizo la directora: un cambio, un pago recibido y un reconocimiento firmado.
        $curso = $this->crearCurso('Taller de danza', $this->casa, $this->maestro);
        $inscripcion = $this->crearInscripcion($this->alumno, $curso, 'FOLIO-0001');
        Pago::create(['id_inscripcion' => $inscripcion->id_inscripcion, 'fecha_pago' => '2026-01-15', 'monto' => 750,
            'numero_recibo' => 'REC-0001', 'id_usuario_recibio' => $this->director->id_director]);
        Constancia::create(['id_inscripcion' => $inscripcion->id_inscripcion, 'fecha_emision' => '2026-07-01',
            'codigo_verificacion' => 'COD-777', 'firmado_por' => $this->director->id_director]);
        app(RegistroModificacionService::class)->registrar($this->director->usuario, 'CREAR', 'Curso', 'Creó el curso Taller de danza');
    }

    public function test_la_ficha_del_director_muestra_lo_que_hizo_y_sigue_tras_la_baja(): void
    {
        $this->actingAs($this->general)->get("/directores/{$this->director->id_director}")->assertOk()
            ->assertSee('Cambios que realizó')->assertSee('Creó el curso Taller de danza')
            ->assertSee('Pagos que registró')->assertSee('REC-0001')->assertSee('$750.00')
            ->assertSee('Reconocimientos que expidió')->assertSee('COD-777');

        Sanctum::actingAs($this->general);
        $this->deleteJson("/api/directores/{$this->director->id_director}", ['motivo_baja' => 'Terminó su cargo'])->assertOk();

        $this->actingAs($this->general)->get("/directores/{$this->director->id_director}")->assertOk()
            ->assertSee('Terminó su cargo')->assertSee('Creó el curso Taller de danza')->assertSee('COD-777');

        $this->getJson("/api/directores/{$this->director->id_director}/historial")->assertOk()
            ->assertJsonPath('persona.estado', 'INACTIVO')
            ->assertJsonPath('persona.motivo_baja', 'Terminó su cargo')
            ->assertJsonPath('historial.pagos.total', 750);
    }

    public function test_el_filtro_de_fechas_y_el_pdf(): void
    {
        $this->actingAs($this->general)->get("/directores/{$this->director->id_director}?desde=2026-06-01")->assertOk()
            ->assertSee('COD-777')->assertDontSee('REC-0001');

        // Una fecha mal escrita se ignora.
        $this->actingAs($this->general)->get("/directores/{$this->director->id_director}?desde=no-es-fecha")->assertOk()->assertSee('REC-0001');

        $this->actingAs($this->general)->get(route('historial.pdf', ['director', $this->director->id_director]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_el_historial_del_alumno_y_del_tutor(): void
    {
        // Cambios sobre su propio registro: la baja y la reactivación.
        $this->actingAs($this->director->usuario)->from('/alumnos')
            ->delete("/alumnos/{$this->alumno->id_alumno}", ['motivo_baja' => 'Se cambió de ciudad']);
        $this->actingAs($this->director->usuario)->from('/alumnos')->post("/alumnos/{$this->alumno->id_alumno}/reactivar");

        $this->actingAs($this->director->usuario)->get("/alumnos/{$this->alumno->id_alumno}")->assertOk()
            ->assertSee('Cambios en su registro')->assertSee('Se cambió de ciudad')->assertSee('Reactivó')
            ->assertSee('FOLIO-0001')->assertSee('REC-0001')->assertSee('COD-777');

        $this->actingAs($this->director->usuario)->get("/tutores/{$this->tutor->id_tutor}")->assertOk()->assertSee('Historial');
        $this->actingAs($this->director->usuario)->get(route('historial.pdf', ['alumno', $this->alumno->id_alumno]))->assertOk();
    }

    public function test_quien_puede_ver_el_historial(): void
    {
        $conArea = $this->crearAdministrador('admin.historial', areas: ['modificaciones', 'alumnos', 'directores']);
        $sinArea = $this->crearAdministrador('admin.sin', areas: ['alumnos', 'directores']);
        $otroDirector = $this->crearDirector('directorb', $this->crearCasa('Casa B'))->usuario;

        // Administradores: con el área sí, sin ella no.
        $this->actingAs($conArea)->get("/alumnos/{$this->alumno->id_alumno}")->assertOk()->assertSee('id="historial"', false);
        $this->actingAs($sinArea)->get("/alumnos/{$this->alumno->id_alumno}")->assertOk()->assertDontSee('id="historial"', false);
        $this->actingAs($sinArea)->get(route('historial.pdf', ['alumno', $this->alumno->id_alumno]))->assertForbidden();

        // Director: los de su casa sí; otros directores y otras casas no.
        $this->actingAs($this->director->usuario)->get(route('historial.pdf', ['maestro', $this->maestro->id_maestro]))->assertOk();
        $this->actingAs($this->director->usuario)->get(route('historial.pdf', ['director', $this->director->id_director]))->assertForbidden();
        $this->actingAs($otroDirector)->get(route('historial.pdf', ['alumno', $this->alumno->id_alumno]))->assertForbidden();
        $this->actingAs($otroDirector)->get(route('historial.pdf', ['maestro', $this->maestro->id_maestro]))->assertForbidden();

        Sanctum::actingAs($otroDirector);
        $this->getJson("/api/alumnos/{$this->alumno->id_alumno}/historial")->assertForbidden();
        $this->getJson("/api/maestros/{$this->maestro->id_maestro}/historial")->assertForbidden();

        // El maestro no ve historiales.
        Sanctum::actingAs($this->maestro->usuario);
        $this->getJson("/api/maestros/{$this->maestro->id_maestro}/historial")->assertForbidden();
    }

    public function test_el_historial_general_filtra_por_persona_dada_de_baja_y_por_accion(): void
    {
        Sanctum::actingAs($this->director->usuario);
        $this->deleteJson("/api/maestros/{$this->maestro->id_maestro}", ['motivo_baja' => 'Terminó su contrato'])->assertOk();
        $this->actingAs($this->general)->put("/directores/{$this->director->id_director}", [
            'nombre' => 'Prueba', 'apellido_paterno' => 'Directora', 'usuario_login' => 'directora',
            'correo_electronico' => 'directora@prueba.test', 'telefono' => '9610000000', 'id_casa_cultura' => $this->casa->id_casa_cultura,
            'numero_empleado' => 'EMP-DIRECTORA', 'area' => 'Área de prueba', 'fecha_inicio_cargo' => '2026-01-01',
            'estado' => 'INACTIVO', 'motivo_baja' => 'Renuncia',
        ])->assertSessionHasNoErrors();

        // La directora ya está dada de baja, pero sigue en el filtro.
        $this->actingAs($this->general)->get('/modificaciones')->assertOk()
            ->assertSee('Dadas de baja')->assertSee('value="u:'.$this->director->id_director.'"', false);

        $this->actingAs($this->general)->get("/modificaciones?id_usuario={$this->director->id_director}&accion=BAJA")->assertOk()
            ->assertSee('Dio de baja al maestro')->assertDontSee('Creó el curso Taller de danza')->assertDontSee('Renuncia');
    }
}
