<?php

namespace Tests\Feature;

use App\Models\Administrador;
use App\Models\CasaCultura;
use App\Models\Usuario;
use App\Services\AdministradorActivoService;
use App\Services\DatosLaboralesService;
use App\Services\PermisoAreaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Fase 4: administrador general, permisos por área de los demás
 * administradores (menú, web y API), consulta de las secciones del director y
 * número de empleado y área de administradores y directores.
 */
class PermisosPorAreaTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private Usuario $general;

    private CasaCultura $casa;

    private Usuario $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->general = $this->crearAdministrador('admin', general: true);
        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
    }

    /** Todas las áreas menos las indicadas. */
    private function todasMenos(string ...$quitar): array
    {
        return array_values(array_diff(array_keys(PermisoAreaService::AREAS), $quitar));
    }

    private function datosAdministrador(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Nuevo',
            'apellido_paterno' => 'Admin',
            'usuario_login' => 'nuevo.admin',
            'correo_electronico' => 'nuevo.admin@prueba.test',
            'contrasena' => 'Correcta-2026',
            'telefono' => '9610000000',
            'numero_empleado' => 'EMP-100',
            'area' => 'Dirección de Casas de Cultura',
            'areas' => ['casas', 'alumnos'],
        ], $cambios);
    }

    // --------------------------------------------------------- Áreas (403)

    public function test_un_administrador_sin_el_area_alumnos_recibe_403_en_alumnos(): void
    {
        $sinAlumnos = $this->crearAdministrador('sinalumnos', areas: $this->todasMenos('alumnos'));
        $tutor = $this->crearTutor('Tutor', $this->casa);
        $alumno = $this->crearAlumno('Alumno', $this->casa, $tutor, 'GOMC800101HCSRRR09');

        $this->actingAs($sinAlumnos)->get('/alumnos')->assertForbidden();
        $this->actingAs($sinAlumnos)->get("/alumnos/{$alumno->id_alumno}")->assertForbidden();

        Sanctum::actingAs($sinAlumnos);
        $this->getJson('/api/alumnos')->assertForbidden()
            ->assertJson(['message' => PermisoAreaService::mensajeSinArea('alumnos')]);

        // Con el área sí entra (solo a consultar).
        $conAlumnos = $this->crearAdministrador('conalumnos', areas: ['alumnos']);
        $this->actingAs($conAlumnos)->get('/alumnos')->assertOk()->assertSee('Alumno');
        $this->actingAs($conAlumnos)->get("/alumnos/{$alumno->id_alumno}")->assertOk();
        Sanctum::actingAs($conAlumnos);
        $this->getJson('/api/alumnos')->assertOk()->assertJsonCount(1);
    }

    public function test_las_areas_limitan_web_y_api_de_cada_seccion(): void
    {
        $soloCasas = $this->crearAdministrador('solocasas', areas: ['casas']);

        $this->actingAs($soloCasas)->get('/casas-cultura')->assertOk();
        foreach (['/directores', '/modificaciones', '/cursos', '/maestros', '/tutores', '/inscripciones', '/pagos', '/constancias', '/asistencia', '/estadisticas'] as $url) {
            $this->actingAs($soloCasas)->get($url)->assertForbidden();
        }

        Sanctum::actingAs($soloCasas);
        $this->getJson('/api/casas-cultura')->assertOk();
        foreach (['/api/directores', '/api/cursos', '/api/maestros', '/api/tutores', '/api/inscripciones', '/api/pagos', '/api/constancias', '/api/asistencias', '/api/estadisticas/generales'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
    }

    public function test_el_menu_solo_muestra_las_areas_marcadas(): void
    {
        $admin = $this->crearAdministrador('menu', areas: ['casas', 'alumnos']);

        $this->actingAs($admin)->get('/dashboard')->assertOk()
            ->assertSee('Casas de cultura')
            ->assertSee(route('alumnos.index'), false)
            ->assertDontSee(route('directores.index'), false)
            ->assertDontSee(route('administradores.index'), false)
            ->assertDontSee(route('modificaciones.index'), false)
            ->assertDontSee(route('cursos.index'), false);

        $this->actingAs($this->general)->get('/dashboard')->assertOk()
            ->assertSee(route('administradores.index'), false)
            ->assertSee(route('directores.index'), false)
            ->assertSee(route('modificaciones.index'), false);
    }

    public function test_en_las_secciones_del_director_el_administrador_solo_consulta(): void
    {
        $admin = $this->crearAdministrador('consulta');
        $maestro = $this->crearMaestro('maestroa', $this->casa);
        $tutor = $this->crearTutor('Tutor', $this->casa);
        $alumno = $this->crearAlumno('Alumno', $this->casa, $tutor, 'GOMC800101HCSRRR09');
        $curso = $this->crearCurso('Taller de pintura', $this->casa, $maestro);
        $this->crearInscripcion($alumno, $curso, 'FOLIO-0001');

        foreach (['/cursos', "/cursos/{$curso->id_curso}", '/maestros', "/maestros/{$maestro->id_maestro}", '/tutores',
            "/tutores/{$tutor->id_tutor}", '/alumnos', '/inscripciones', '/pagos', '/constancias', '/asistencia', "/asistencia?id_curso={$curso->id_curso}"] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        // Las altas y los cambios siguen siendo del director.
        foreach (['/cursos-nuevo', '/maestros-nuevo', '/tutores/create', '/alumnos-nuevo', '/inscripciones-nueva', '/pagos-nuevo', '/constancias-nueva', "/alumnos/{$alumno->id_alumno}/editar"] as $url) {
            $this->actingAs($admin)->get($url)->assertForbidden();
        }
        $this->actingAs($admin)->post('/tutores', ['nombre' => 'X', 'apellido_paterno' => 'Y', 'email' => 'x@prueba.test'])->assertForbidden();

        Sanctum::actingAs($admin);
        $this->getJson('/api/cursos')->assertOk();
        $this->getJson('/api/tutores')->assertOk();
        $this->postJson('/api/cursos', ['nombre_curso' => 'Otro'])->assertForbidden();
        $this->deleteJson("/api/alumnos/{$alumno->id_alumno}")->assertForbidden();
        $this->assertDatabaseHas('alumno', ['id_alumno' => $alumno->id_alumno]);
    }

    // ------------------------------------------- Sección Administradores

    public function test_un_administrador_no_general_no_puede_crear_administradores(): void
    {
        $otro = $this->crearAdministrador('otro');

        $this->actingAs($otro)->get('/administradores')->assertForbidden();
        $this->actingAs($otro)->get('/administradores/create')->assertForbidden();
        $this->actingAs($otro)->post('/administradores', $this->datosAdministrador())->assertForbidden();
        $this->actingAs($otro)->get("/administradores/{$this->general->id_usuario}/edit")->assertForbidden();

        Sanctum::actingAs($otro);
        $this->getJson('/api/administradores')->assertForbidden()
            ->assertJson(['message' => PermisoAreaService::MENSAJE_SOLO_GENERAL]);
        $this->postJson('/api/administradores', $this->datosAdministrador())->assertForbidden();
        // Tampoco puede darse permisos a sí mismo ni editar al general.
        $this->putJson("/api/administradores/{$otro->id_usuario}", ['areas' => ['casas']])->assertForbidden();
        $this->putJson("/api/administradores/{$this->general->id_usuario}", ['nombre' => 'Cambiado'])->assertForbidden();

        $this->assertDatabaseMissing('usuario', ['usuario_login' => 'nuevo.admin']);
        $this->assertSame('Prueba', $this->general->fresh()->nombre);
    }

    public function test_el_administrador_general_si_crea_administradores_con_sus_areas(): void
    {
        $this->actingAs($this->general)->get('/administradores/create')->assertOk()
            ->assertSee('Áreas a las que tiene acceso')->assertSee('name="areas[]"', false);

        $this->actingAs($this->general)->post('/administradores', $this->datosAdministrador())
            ->assertSessionHasNoErrors()->assertRedirect(route('administradores.index'));

        $nuevo = Administrador::where('numero_empleado', 'EMP-100')->firstOrFail();
        $this->assertFalse($nuevo->es_general);
        $this->assertSame('Dirección de Casas de Cultura', $nuevo->area);
        $this->assertEqualsCanonicalizing(['casas', 'alumnos'], app(PermisoAreaService::class)->areasDe($nuevo->id_administrador));

        // Por la API, y al editar se reemplazan sus áreas.
        Sanctum::actingAs($this->general);
        $this->postJson('/api/administradores', $this->datosAdministrador([
            'usuario_login' => 'api.admin', 'correo_electronico' => 'api.admin@prueba.test', 'numero_empleado' => 'EMP-200', 'areas' => ['pagos'],
        ]))->assertCreated()->assertJsonPath('areas', ['pagos'])->assertJsonPath('es_general', false);

        $this->putJson("/api/administradores/{$nuevo->id_administrador}", ['areas' => ['estadisticas', 'inventada']])
            ->assertStatus(422)->assertJsonValidationErrors('areas.1');
        $this->putJson("/api/administradores/{$nuevo->id_administrador}", ['areas' => ['estadisticas']])
            ->assertOk()->assertJsonPath('areas', ['estadisticas']);

        // En la web, desmarcar todas las casillas le quita todas las áreas.
        $this->actingAs($this->general)->put("/administradores/{$nuevo->id_administrador}", [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Admin', 'usuario_login' => 'nuevo.admin',
            'correo_electronico' => 'nuevo.admin@prueba.test', 'numero_empleado' => 'EMP-100', 'area' => 'Otra',
            'telefono' => '9610000000', 'estado' => 'ACTIVO', 'areas_enviadas' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame([], app(PermisoAreaService::class)->areasDe($nuevo->id_administrador));
    }

    public function test_el_administrador_general_no_se_puede_desactivar_ni_eliminar(): void
    {
        // El general siempre tiene todas las áreas y no ve el checklist ni el estado.
        $this->actingAs($this->general)->get("/administradores/{$this->general->id_usuario}/edit")->assertOk()
            ->assertDontSee('name="areas[]"', false)->assertDontSee('name="estado"', false);

        // Ni otro "general" (un segundo general solo existiría si se marca en la base) puede tocarlo.
        $otroGeneral = $this->crearAdministrador('otrogeneral', general: true);
        $this->actingAs($otroGeneral)->from('/administradores')->delete("/administradores/{$this->general->id_usuario}")
            ->assertSessionHas('error', AdministradorActivoService::MENSAJE_GENERAL);

        Sanctum::actingAs($otroGeneral);
        $this->putJson("/api/administradores/{$this->general->id_usuario}", ['estado' => 'INACTIVO', 'motivo_baja' => 'Prueba'])
            ->assertStatus(422)->assertJson(['message' => AdministradorActivoService::MENSAJE_GENERAL]);
        $this->deleteJson("/api/administradores/{$this->general->id_usuario}")
            ->assertStatus(422)->assertJson(['message' => AdministradorActivoService::MENSAJE_GENERAL]);

        $this->assertDatabaseHas('usuario', ['id_usuario' => $this->general->id_usuario, 'estado' => 'ACTIVO']);

        // Mandar es_general en el alta no crea otro general.
        Sanctum::actingAs($this->general);
        $this->postJson('/api/administradores', $this->datosAdministrador(['es_general' => true]))->assertCreated();
        $this->assertFalse((bool) Administrador::where('numero_empleado', 'EMP-100')->value('es_general'));
    }

    // ------------------------------------------- Número de empleado y área

    public function test_numero_de_empleado_y_area_son_obligatorios_y_el_numero_unico(): void
    {
        $this->actingAs($this->general)->post('/administradores', $this->datosAdministrador(['numero_empleado' => '', 'area' => '']))
            ->assertSessionHasErrors(['numero_empleado' => 'El número de empleado es obligatorio.', 'area' => 'El área es obligatoria.']);

        // EMP-ADMIN ya es del administrador general.
        $this->actingAs($this->general)->post('/administradores', $this->datosAdministrador(['numero_empleado' => 'EMP-ADMIN']))
            ->assertSessionHasErrors(['numero_empleado' => DatosLaboralesService::MENSAJE_EMPLEADO_REPETIDO]);

        // Entre directores: EMP-DIRECTORA ya es de la directora. Un número de
        // administrador sí se puede repetir en directores (único por tabla).
        $casaLibre = $this->crearCasa('Casa libre');
        $director = [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Director', 'usuario_login' => 'nuevo.director',
            'correo_electronico' => 'nuevo.director@prueba.test', 'contrasena' => 'Correcta-2026', 'telefono' => '9610000000',
            'id_casa_cultura' => $casaLibre->id_casa_cultura, 'area' => 'Casa libre',
        ];
        Sanctum::actingAs($this->general);
        $this->postJson('/api/directores', $director + ['numero_empleado' => 'EMP-DIRECTORA'])
            ->assertStatus(422)->assertJsonPath('errors.numero_empleado.0', DatosLaboralesService::MENSAJE_EMPLEADO_REPETIDO);
        $this->postJson('/api/directores', $director)
            ->assertStatus(422)->assertJsonPath('errors.numero_empleado.0', 'El número de empleado es obligatorio.');
        $this->postJson('/api/directores', $director + ['numero_empleado' => 'EMP-ADMIN'])->assertCreated();
        $this->assertDatabaseHas('director', ['numero_empleado' => 'EMP-ADMIN', 'area' => 'Casa libre']);
    }

    public function test_un_director_viejo_sin_numero_de_empleado_lo_pide_al_editar(): void
    {
        DB::table('director')->where('id_director', $this->director->id_usuario)->update(['numero_empleado' => null, 'area' => null]);

        $this->actingAs($this->general)->get('/directores')->assertOk();
        $this->actingAs($this->general)->get("/directores/{$this->director->id_usuario}/edit")->assertOk()
            ->assertSee('name="numero_empleado"', false)->assertSee('name="area"', false);

        Sanctum::actingAs($this->general);
        $this->putJson("/api/directores/{$this->director->id_usuario}", ['nombre' => 'Cambiada'])
            ->assertStatus(422)->assertJsonValidationErrors(['numero_empleado', 'area']);
        $this->putJson("/api/directores/{$this->director->id_usuario}", ['numero_empleado' => 'EMP-777', 'area' => 'Casa A'])
            ->assertOk();
        $this->assertDatabaseHas('director', ['id_director' => $this->director->id_usuario, 'numero_empleado' => 'EMP-777', 'area' => 'Casa A']);
    }
}
