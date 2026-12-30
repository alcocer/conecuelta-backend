<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Director;
use App\Models\Maestro;
use App\Models\Modificacion;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\AsignacionDirectorService;
use App\Services\BajaPersonaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * "Dar de baja" en lugar de eliminar: la persona queda INACTIVA con fecha y
 * motivo, sin perder filas ni archivos; deja de poder entrar y de aparecer
 * en las listas para registros nuevos, y se puede reactivar.
 */
class BajaPersonasTest extends TestCase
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
        $this->maestro = $this->crearMaestro('maestrobaja', $this->casa);
        $this->tutor = $this->crearTutor('TutorBaja', $this->casa);
        $this->alumno = $this->crearAlumno('AlumnoBaja', $this->casa, $this->tutor, 'AAAA000101HCSXXXA1');
    }

    // ------------------------------------------- No borra filas ni archivos

    public function test_la_baja_no_borra_filas_ni_archivos_y_guarda_fecha_y_motivo(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('maestros/foto.jpg', 'foto');
        Storage::disk('local')->put('maestros/ine.pdf', 'ine');
        $this->maestro->forceFill(['foto' => 'maestros/foto.jpg', 'ine_documento' => 'maestros/ine.pdf'])->save();
        $curso = $this->crearCurso('Taller', $this->casa, $this->maestro);
        $this->crearInscripcion($this->alumno, $curso, 'FOLIO-0001');

        $this->actingAs($this->director->usuario)->from('/maestros')
            ->delete("/maestros/{$this->maestro->id_maestro}", ['motivo_baja' => 'Terminó su contrato'])
            ->assertRedirect('/maestros')->assertSessionHas('exito');

        $usuario = Usuario::find($this->maestro->id_maestro);
        $this->assertSame('INACTIVO', $usuario->estado);
        $this->assertSame('Terminó su contrato', $usuario->motivo_baja);
        $this->assertNotNull($usuario->fecha_baja);
        $this->assertDatabaseHas('maestro', ['id_maestro' => $this->maestro->id_maestro]);
        $this->assertDatabaseHas('curso', ['id_curso' => $curso->id_curso, 'id_maestro' => $this->maestro->id_maestro]);
        Storage::disk('local')->assertExists(['maestros/foto.jpg', 'maestros/ine.pdf']);

        // La bitácora la anota como BAJA con el motivo.
        $baja = Modificacion::where('accion', 'BAJA')->sole();
        $this->assertSame('Maestro', $baja->entidad);
        $this->assertSame($this->maestro->id_maestro, (int) $baja->id_registro);
        $this->assertStringContainsString('Terminó su contrato', $baja->descripcion);
    }

    public function test_la_baja_de_alumno_y_tutor_conserva_sus_registros(): void
    {
        $this->actingAs($this->director->usuario)->from('/alumnos')
            ->delete("/alumnos/{$this->alumno->id_alumno}", ['motivo_baja' => 'Se cambió de ciudad'])->assertSessionHas('exito');
        $this->actingAs($this->director->usuario)->from('/tutores')
            ->delete("/tutores/{$this->tutor->id_tutor}", ['motivo_baja' => 'Ya no es tutor'])->assertSessionHas('exito');

        $this->assertDatabaseHas('alumno', ['id_alumno' => $this->alumno->id_alumno]);
        $this->assertDatabaseHas('usuario', ['id_usuario' => $this->alumno->id_alumno, 'estado' => 'INACTIVO']);
        $this->assertDatabaseHas('tutor', ['id_tutor' => $this->tutor->id_tutor, 'estado' => 'INACTIVO', 'motivo_baja' => 'Ya no es tutor']);
    }

    public function test_api_delete_da_de_baja_y_responde_el_registro(): void
    {
        Sanctum::actingAs($this->director->usuario);

        $this->deleteJson("/api/alumnos/{$this->alumno->id_alumno}", ['motivo_baja' => 'Baja voluntaria'])
            ->assertOk()
            ->assertJsonPath('id_alumno', $this->alumno->id_alumno)
            ->assertJsonPath('usuario.estado', 'INACTIVO')
            ->assertJsonPath('usuario.motivo_baja', 'Baja voluntaria');

        $this->deleteJson("/api/tutores/{$this->tutor->id_tutor}", ['motivo_baja' => 'Baja voluntaria'])
            ->assertOk()->assertJsonPath('estado', 'INACTIVO');

        $this->assertDatabaseHas('alumno', ['id_alumno' => $this->alumno->id_alumno]);
        $this->assertDatabaseHas('tutor', ['id_tutor' => $this->tutor->id_tutor]);

        // Los listados de la API muestran los activos por defecto.
        $this->getJson('/api/alumnos')->assertOk()->assertJsonCount(0);
        $this->getJson('/api/alumnos?estado=inactivos')->assertOk()->assertJsonCount(1);
    }

    // ------------------------------------------- El motivo es obligatorio

    public function test_sin_motivo_no_se_da_de_baja_por_boton_ni_por_api(): void
    {
        $this->actingAs($this->director->usuario)->from('/maestros')
            ->delete("/maestros/{$this->maestro->id_maestro}")
            ->assertSessionHasErrors(['motivo_baja' => 'Escribe el motivo de la baja.']);

        Sanctum::actingAs($this->director->usuario);
        $this->deleteJson("/api/maestros/{$this->maestro->id_maestro}", ['motivo_baja' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('motivo_baja');
        $this->deleteJson("/api/maestros/{$this->maestro->id_maestro}", ['motivo_baja' => str_repeat('x', 501)])
            ->assertStatus(422)->assertJsonValidationErrors('motivo_baja');

        $this->assertSame('ACTIVO', Usuario::find($this->maestro->id_maestro)->estado);
    }

    public function test_sin_motivo_no_se_pasa_a_inactivo_desde_el_formulario_ni_la_api(): void
    {
        $otro = $this->crearAdministrador('otro');

        // Formulario web: pide el motivo.
        $this->actingAs($this->general)->from("/administradores/{$otro->id_usuario}/edit")
            ->put("/administradores/{$otro->id_usuario}", ['usuario_login' => 'otro', 'telefono' => '9610000000', 'estado' => 'INACTIVO'])
            ->assertSessionHasErrors(['motivo_baja' => 'Escribe el motivo de la baja.']);
        $this->assertSame('ACTIVO', $otro->fresh()->estado);

        // El campo aparece en el formulario de edición.
        $this->actingAs($this->general)->get("/administradores/{$otro->id_usuario}/edit")
            ->assertOk()->assertSee('name="motivo_baja"', false);

        // Con motivo sí, y se guarda.
        $this->actingAs($this->general)
            ->put("/administradores/{$otro->id_usuario}", ['usuario_login' => 'otro', 'telefono' => '9610000000', 'estado' => 'INACTIVO', 'motivo_baja' => 'Cambio de área'])
            ->assertSessionHasNoErrors();
        $this->assertSame('INACTIVO', $otro->fresh()->estado);
        $this->assertSame('Cambio de área', $otro->fresh()->motivo_baja);
        $this->assertSame(1, Modificacion::where('accion', 'BAJA')->count());

        // API del director (PUT) y del tutor (PUT).
        Sanctum::actingAs($this->general);
        $this->putJson("/api/directores/{$this->director->id_director}", ['estado' => 'INACTIVO'])
            ->assertStatus(422)->assertJsonValidationErrors('motivo_baja');
        $this->putJson("/api/directores/{$this->director->id_director}", ['estado' => 'INACTIVO', 'motivo_baja' => 'Renuncia'])
            ->assertOk();
        $this->assertSame('Renuncia', Usuario::find($this->director->id_director)->motivo_baja);

        Sanctum::actingAs($this->crearDirector('directorb', $this->crearCasa('Casa B'))->usuario);
        $tutorB = $this->crearTutor('TutorDeB', CasaCultura::where('nombre', 'Casa B')->first());
        $datosTutor = ['nombre' => 'TutorDeB', 'apellido_paterno' => 'Prueba', 'email' => 'tutorb@prueba.test', 'estado' => 'INACTIVO'];
        $this->putJson("/api/tutores/{$tutorB->id_tutor}", $datosTutor)->assertStatus(422)->assertJsonValidationErrors('motivo_baja');
        $this->putJson("/api/tutores/{$tutorB->id_tutor}", $datosTutor + ['motivo_baja' => 'Ya no es tutor'])
            ->assertOk()->assertJsonPath('estado', 'INACTIVO')->assertJsonPath('motivo_baja', 'Ya no es tutor');
    }

    // ------------------------------------------- Acceso

    public function test_la_persona_dada_de_baja_no_puede_entrar_y_pierde_sus_tokens(): void
    {
        // Solo administradores y directores inician sesión: se prueba con un director.
        $directorBaja = $this->crearDirector('directorbaja', $this->crearCasa('Casa de la baja'))->usuario;
        $directorBaja->createToken('app');
        $this->assertSame(1, $directorBaja->tokens()->count());

        Sanctum::actingAs($this->general);
        $this->deleteJson("/api/directores/{$directorBaja->id_usuario}", ['motivo_baja' => 'Terminó su cargo'])->assertOk();

        $this->assertSame(0, $directorBaja->tokens()->count());

        $this->app['auth']->forgetGuards();
        $this->from('/login')->post('/login', ['login' => 'directorbaja', 'contrasena' => 'Correcta-2026'])
            ->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->postJson('/api/login', ['login' => 'directorbaja', 'contrasena' => 'Correcta-2026'])->assertStatus(403);
    }

    // ------------------------------------------- Reglas que se conservan

    public function test_nadie_se_da_de_baja_a_si_mismo_ni_al_general(): void
    {
        $this->actingAs($this->general)->from('/administradores')
            ->delete("/administradores/{$this->general->id_usuario}", ['motivo_baja' => 'Prueba'])
            ->assertSessionHas('error');
        $this->assertSame('ACTIVO', $this->general->fresh()->estado);

        // El director no gestiona directores, tampoco a sí mismo.
        Sanctum::actingAs($this->director->usuario);
        $this->deleteJson("/api/directores/{$this->director->id_director}", ['motivo_baja' => 'Prueba'])->assertStatus(403);
    }

    public function test_sin_permiso_no_se_da_de_baja(): void
    {
        // Un director de otra casa no puede dar de baja a esta gente.
        $otro = $this->crearDirector('directorb', $this->crearCasa('Casa B'))->usuario;
        Sanctum::actingAs($otro);
        $this->deleteJson("/api/alumnos/{$this->alumno->id_alumno}", ['motivo_baja' => 'Prueba'])->assertStatus(403);

        // El administrador solo consulta alumnos, maestros y tutores.
        Sanctum::actingAs($this->general);
        $this->deleteJson("/api/alumnos/{$this->alumno->id_alumno}", ['motivo_baja' => 'Prueba'])->assertStatus(403);

        $this->assertSame('ACTIVO', Usuario::find($this->alumno->id_alumno)->estado);
    }

    public function test_la_baja_del_director_deja_la_casa_sin_director(): void
    {
        $this->actingAs($this->general)->from('/directores')
            ->delete("/directores/{$this->director->id_director}", ['motivo_baja' => 'Terminó su cargo'])
            ->assertSessionHas('exito');

        $this->assertNull($this->casa->fresh()->id_director);
        $this->assertDatabaseHas('director', ['id_director' => $this->director->id_director]);
    }

    // ------------------------------------------- Reactivar

    public function test_reactivar_vuelve_a_activo_y_se_anota(): void
    {
        $this->actingAs($this->director->usuario)->from('/alumnos')
            ->delete("/alumnos/{$this->alumno->id_alumno}", ['motivo_baja' => 'Se cambió de ciudad']);

        $this->actingAs($this->director->usuario)->from('/alumnos')
            ->post("/alumnos/{$this->alumno->id_alumno}/reactivar")->assertSessionHas('exito');

        $usuario = Usuario::find($this->alumno->id_alumno);
        $this->assertSame('ACTIVO', $usuario->estado);
        // El motivo de la baja anterior no se borra.
        $this->assertSame('Se cambió de ciudad', $usuario->motivo_baja);
        $this->assertSame(1, Modificacion::where('accion', 'BAJA')->count());
        $this->assertStringContainsString('Reactivó', Modificacion::where('accion', 'ACTUALIZAR')->latest('id_modificacion')->value('descripcion'));

        // API.
        Sanctum::actingAs($this->director->usuario);
        $this->deleteJson("/api/tutores/{$this->tutor->id_tutor}", ['motivo_baja' => 'Prueba'])->assertOk();
        $this->postJson("/api/tutores/{$this->tutor->id_tutor}/reactivar")->assertOk()->assertJsonPath('estado', 'ACTIVO');
        $this->postJson("/api/tutores/{$this->tutor->id_tutor}/reactivar")->assertStatus(422)
            ->assertJson(['message' => BajaPersonaService::MENSAJE_YA_ACTIVA]);
    }

    public function test_reactivar_respeta_un_solo_director_activo_por_casa(): void
    {
        Sanctum::actingAs($this->general);
        $this->deleteJson("/api/directores/{$this->director->id_director}", ['motivo_baja' => 'Licencia'])->assertOk();

        // Llega otro director a la casa.
        $nuevo = $this->crearDirector('nuevodirector', $this->casa);

        $this->postJson("/api/directores/{$this->director->id_director}/reactivar")
            ->assertStatus(422)->assertJson(['message' => AsignacionDirectorService::MENSAJE_CASA_OCUPADA]);
        $this->assertSame('INACTIVO', Usuario::find($this->director->id_director)->estado);

        // Cuando el nuevo se da de baja, el anterior sí se reactiva y recupera la casa.
        $this->deleteJson("/api/directores/{$nuevo->id_director}", ['motivo_baja' => 'Fin de interinato'])->assertOk();
        $this->postJson("/api/directores/{$this->director->id_director}/reactivar")->assertOk();
        $this->assertSame($this->director->id_director, (int) $this->casa->fresh()->id_director);
    }

    // ------------------------------------------- Listas para registros nuevos

    public function test_las_personas_dadas_de_baja_no_aparecen_para_registros_nuevos(): void
    {
        $maestroActivo = $this->crearMaestro('maestroactivo', $this->casa);
        $tutorActivo = $this->crearTutor('TutorActivo', $this->casa);
        $alumnoActivo = $this->crearAlumno('AlumnoActivo', $this->casa, $tutorActivo, 'BBBB000101HCSXXXB2');
        $curso = $this->crearCurso('Taller', $this->casa, $maestroActivo);

        $this->maestro->usuario->forceFill(['estado' => 'INACTIVO'])->save();
        $this->tutor->forceFill(['estado' => 'INACTIVO'])->save();
        $this->alumno->usuario->forceFill(['estado' => 'INACTIVO'])->save();

        $director = $this->director->usuario;
        $this->actingAs($director)->get(route('cursos.create'))->assertOk()
            ->assertSee('Maestroactivo')->assertDontSee('Maestrobaja');
        $this->actingAs($director)->get(route('alumnos.create'))->assertOk()
            ->assertSee('TutorActivo')->assertDontSee('TutorBaja');
        $this->actingAs($director)->get(route('inscripciones.create'))->assertOk()
            ->assertSee('AlumnoActivo')->assertDontSee('AlumnoBaja');

        // Y el servidor los rechaza aunque se manden a mano.
        Sanctum::actingAs($director);
        $this->postJson('/api/inscripciones', ['id_alumno' => $this->alumno->id_alumno, 'id_curso' => $curso->id_curso, 'situacion_pago' => 'PAGO_COMPLETO'])
            ->assertStatus(422)->assertJsonValidationErrors('id_alumno');
        $this->postJson('/api/cursos', ['nombre_curso' => 'Otro', 'id_maestro' => $this->maestro->id_maestro, 'periodo' => 'ENERO-JULIO'])
            ->assertStatus(422);
    }

    public function test_los_listados_filtran_por_estado(): void
    {
        $this->maestro->usuario->forceFill(['estado' => 'INACTIVO'])->save();
        $activo = $this->crearMaestro('maestroactivo', $this->casa);

        $director = $this->director->usuario;
        $this->actingAs($director)->get('/maestros')->assertOk()->assertSee('Maestroactivo')->assertDontSee('Maestrobaja');
        $this->actingAs($director)->get('/maestros?estado=inactivos')->assertOk()->assertSee('Maestrobaja')->assertDontSee('Maestroactivo')
            ->assertSee('Inactivo')->assertSee('Reactivar');
        $this->actingAs($director)->get('/maestros?estado=todos')->assertOk()->assertSee('Maestrobaja')->assertSee('Maestroactivo');
        $this->assertNotNull($activo);
    }

    public function test_los_registros_ligados_siguen_mostrando_el_nombre(): void
    {
        $curso = $this->crearCurso('Taller de pintura', $this->casa, $this->maestro);
        $this->crearInscripcion($this->alumno, $curso, 'FOLIO-0001');
        $this->maestro->usuario->forceFill(['estado' => 'INACTIVO'])->save();
        $this->alumno->usuario->forceFill(['estado' => 'INACTIVO'])->save();

        $this->actingAs($this->director->usuario)->get('/cursos')->assertOk()->assertSee('Taller de pintura')->assertSee('Maestrobaja');
        $this->actingAs($this->director->usuario)->get('/inscripciones')->assertOk()->assertSee('AlumnoBaja');
    }
}
