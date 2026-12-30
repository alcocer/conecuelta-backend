<?php

namespace Tests\Feature;

use App\Http\Middleware\VerificarUsuarioActivo;
use App\Models\Alumno;
use App\Models\Asistencia;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Maestro;
use App\Models\Tutor;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Maestros y alumnos son solo registros: se capturan en el sistema, pero no
 * tienen usuario ni contraseña y nunca inician sesión. Solo entran
 * administradores y directores; la asistencia la captura el director de la
 * casa (o un administrador con el área Asistencia).
 */
class MaestrosYAlumnosSinAccesoTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const CONTRASENA = 'Correcta-2026';

    private const MENSAJE_WEB = 'Usuario o contraseña incorrectos.';

    private CasaCultura $casa;

    private Usuario $director;

    private Usuario $directorB;

    private Maestro $maestro;

    private Tutor $tutor;

    private Alumno $alumno;

    private Curso $curso;

    private Curso $cursoB;

    private Inscripcion $inscripcion;

    private Inscripcion $inscripcionB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->casa = $this->crearCasa('Casa A');
        $casaB = $this->crearCasa('Casa B');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
        $this->directorB = $this->crearDirector('directorb', $casaB)->usuario;

        $this->maestro = $this->crearMaestro('maestroa', $this->casa);
        $this->tutor = $this->crearTutor('TutorA', $this->casa);
        $this->alumno = $this->crearAlumno('AlumnoA', $this->casa, $this->tutor, 'AAAA000101HCSXXXA1');
        $this->curso = $this->crearCurso('Pintura', $this->casa, $this->maestro);
        $this->inscripcion = $this->crearInscripcion($this->alumno, $this->curso, 'FOLIO-A');

        $alumnoB = $this->crearAlumno('AlumnoB', $casaB, $this->crearTutor('TutorB', $casaB), 'BBBB000101HCSXXXB1');
        $this->cursoB = $this->crearCurso('Danza', $casaB, $this->crearMaestro('maestrob', $casaB));
        $this->inscripcionB = $this->crearInscripcion($alumnoB, $this->cursoB, 'FOLIO-B');
    }

    /** Simula un registro viejo: usuario y contraseña de antes del cambio. */
    private function conCredencialesViejas(Usuario $usuario, string $login): Usuario
    {
        $usuario->forceFill(['usuario_login' => $login, 'contrasena' => self::CONTRASENA])->save();

        return $usuario;
    }

    // ------------------------------------------------------------ Login

    public function test_maestro_y_alumno_no_inician_sesion_aunque_tengan_contrasena_vieja(): void
    {
        $this->conCredencialesViejas($this->maestro->usuario, 'maestro.viejo');
        $this->conCredencialesViejas($this->alumno->usuario, 'alumno.viejo');

        foreach (['maestro.viejo', 'alumno.viejo', 'maestroa@prueba.test'] as $login) {
            // Web: mismo mensaje que unas credenciales incorrectas.
            $this->from('/login')->post('/login', ['login' => $login, 'contrasena' => self::CONTRASENA])
                ->assertRedirect('/login')->assertSessionHasErrors('login');
            $this->assertStringStartsWith(self::MENSAJE_WEB, session('errors')->first('login'));
            $this->assertGuest();

            // API: 401 igual que unas credenciales incorrectas, sin token.
            $this->postJson('/api/login', ['login' => $login, 'contrasena' => self::CONTRASENA])
                ->assertStatus(401)->assertJson(['message' => 'Credenciales incorrectas'])->assertJsonMissingPath('token');
        }

        $this->assertSame(0, $this->maestro->usuario->tokens()->count());
        $this->assertSame(0, $this->alumno->usuario->tokens()->count());
    }

    public function test_el_intento_de_un_maestro_cuenta_como_fallido(): void
    {
        $this->conCredencialesViejas($this->maestro->usuario, 'maestro.viejo');

        // Web: cada intento descuenta uno y al sexto ya está bloqueado.
        $this->from('/login')->post('/login', ['login' => 'maestro.viejo', 'contrasena' => self::CONTRASENA]);
        $this->assertSame(self::MENSAJE_WEB.' Te quedan 4 intentos.', session('errors')->first('login'));
        for ($i = 0; $i < 4; $i++) {
            $this->from('/login')->post('/login', ['login' => 'maestro.viejo', 'contrasena' => self::CONTRASENA]);
        }
        $this->from('/login')->post('/login', ['login' => 'maestro.viejo', 'contrasena' => self::CONTRASENA]);
        $this->assertStringStartsWith('Demasiados intentos.', session('errors')->first('login'));

        // API: 5 respuestas 401 y luego 429.
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['login' => 'maestro.viejo', 'contrasena' => self::CONTRASENA])->assertStatus(401);
        }
        $this->postJson('/api/login', ['login' => 'maestro.viejo', 'contrasena' => self::CONTRASENA])
            ->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_el_director_y_el_administrador_si_inician_sesion(): void
    {
        $this->crearAdministrador('admina');

        $this->post('/login', ['login' => 'directora', 'contrasena' => self::CONTRASENA])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->director);

        $this->postJson('/api/login', ['login' => 'admina', 'contrasena' => self::CONTRASENA])->assertOk()->assertJsonStructure(['token']);
    }

    // ------------------------------------------- Sesión o token que hayan quedado

    public function test_un_token_viejo_del_maestro_se_rechaza_y_se_borra(): void
    {
        $token = $this->maestro->usuario->createToken('token-viejo')->plainTextToken;

        $this->withToken($token)->getJson('/api/cursos')
            ->assertForbidden()->assertJson(['message' => VerificarUsuarioActivo::MENSAJE_SIN_ACCESO]);
        $this->assertSame(0, $this->maestro->usuario->tokens()->count());

        // Lo mismo con un alumno autenticado por Sanctum.
        Sanctum::actingAs($this->alumno->usuario);
        $this->getJson('/api/me')->assertForbidden()->assertJson(['message' => VerificarUsuarioActivo::MENSAJE_SIN_ACCESO]);
    }

    public function test_una_sesion_web_del_maestro_o_del_alumno_se_cierra_con_403(): void
    {
        foreach ([$this->maestro->usuario, $this->alumno->usuario] as $usuario) {
            $this->actingAs($usuario)->get('/dashboard')
                ->assertForbidden()->assertSee(VerificarUsuarioActivo::MENSAJE_SIN_ACCESO);
            $this->assertGuest('web');
            $this->app['auth']->forgetGuards();
        }
    }

    // ------------------------------------------- Maestros sin usuario ni contraseña

    public function test_el_formulario_del_maestro_ya_no_pide_usuario_ni_contrasena(): void
    {
        foreach (['/maestros-nuevo', "/maestros/{$this->maestro->id_maestro}/editar"] as $url) {
            $this->actingAs($this->director)->get($url)->assertOk()
                ->assertDontSee('name="usuario_login"', false)->assertDontSee('name="contrasena"', false)
                ->assertDontSee('name="contrasena_confirmation"', false)
                ->assertDontSee('Usuario de acceso')->assertDontSee('Restablecer contraseña');
        }
        $this->assertFalse(Route::has('maestros.restablecer'));

        $datos = [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Maestro', 'correo_electronico' => 'nuevo.maestro@prueba.test',
            'telefono' => '9610000000', 'id_casa_cultura' => $this->casa->id_casa_cultura,
        ];

        // Web: se registra sin usuario ni contraseña; si llegan, se ignoran.
        $this->actingAs($this->director)->post('/maestros', $datos + ['usuario_login' => 'colado', 'contrasena' => 'Colada-2026'])
            ->assertSessionHasNoErrors();
        $web = Usuario::where('correo_electronico', 'nuevo.maestro@prueba.test')->sole();
        $this->assertSame('MAESTRO', $web->rol);
        $this->assertNull($web->usuario_login);
        $this->assertNull($web->contrasena);

        // API.
        Sanctum::actingAs($this->director);
        $this->postJson('/api/maestros', array_merge($datos, ['correo_electronico' => 'api.maestro@prueba.test']))->assertCreated();
        $api = Usuario::where('correo_electronico', 'api.maestro@prueba.test')->sole();
        $this->assertNull($api->usuario_login);
        $this->assertNull($api->contrasena);
        $this->postJson("/api/maestros/{$api->id_usuario}/restablecer-contrasena", ['contrasena' => 'Otra-2026', 'contrasena_confirmation' => 'Otra-2026'])
            ->assertNotFound();
    }

    public function test_al_registrar_un_alumno_no_se_crea_usuario_ni_contrasena(): void
    {
        $datos = fn (string $curp) => [
            'nombre' => 'Sofia', 'apellido_paterno' => 'Ramirez', 'curp' => $curp,
            'id_tutor' => $this->tutor->id_tutor, 'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => '0', 'tiene_alergia' => '0',
        ];

        $this->actingAs($this->director)->get('/alumnos-nuevo')->assertOk()
            ->assertDontSee('name="usuario_login"', false)->assertDontSee('name="contrasena"', false);
        $this->actingAs($this->director)->post('/alumnos', $datos('RACS120310MCSMRF01'))->assertSessionHasNoErrors();

        Sanctum::actingAs($this->director);
        $this->postJson('/api/alumnos', $datos('GOMC800101HCSRRR09'))->assertCreated();

        foreach (['RACS120310MCSMRF01', 'GOMC800101HCSRRR09'] as $curp) {
            $usuario = Alumno::where('curp', $curp)->sole()->usuario;
            $this->assertSame('ALUMNO', $usuario->rol);
            $this->assertNull($usuario->usuario_login);
            $this->assertNull($usuario->contrasena);
        }
    }

    // ------------------------------------------- Asistencia

    public function test_el_director_captura_la_asistencia_de_los_cursos_de_su_casa(): void
    {
        $this->actingAs($this->director)->get("/asistencia/tomar?id_curso={$this->curso->id_curso}")
            ->assertOk()->assertSee('AlumnoA')->assertSee('Pintura')->assertDontSee('Danza');

        $this->actingAs($this->director)->post('/asistencia', [
            'id_curso' => $this->curso->id_curso, 'fecha_clase' => '2026-12-14',
            'inscripciones' => [$this->inscripcion->id_inscripcion], 'presentes' => [$this->inscripcion->id_inscripcion],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(Asistencia::where(['id_inscripcion' => $this->inscripcion->id_inscripcion, 'fecha_clase' => '2026-12-14'])->sole()->presente);

        // API.
        Sanctum::actingAs($this->director);
        $this->postJson('/api/asistencias', ['id_inscripcion' => $this->inscripcion->id_inscripcion, 'fecha_clase' => '2026-12-21', 'presente' => false])
            ->assertSuccessful();
    }

    public function test_el_director_no_captura_la_asistencia_de_otra_casa(): void
    {
        $this->actingAs($this->director)->get("/asistencia/tomar?id_curso={$this->cursoB->id_curso}")->assertForbidden();
        $this->actingAs($this->director)->post('/asistencia', [
            'id_curso' => $this->cursoB->id_curso, 'fecha_clase' => '2026-12-14',
            'inscripciones' => [$this->inscripcionB->id_inscripcion], 'presentes' => [$this->inscripcionB->id_inscripcion],
        ])->assertForbidden();

        // Tampoco colando una inscripción de la otra casa en la lista de su curso.
        $this->actingAs($this->director)->post('/asistencia', [
            'id_curso' => $this->curso->id_curso, 'fecha_clase' => '2026-12-14',
            'inscripciones' => [$this->inscripcion->id_inscripcion, $this->inscripcionB->id_inscripcion], 'presentes' => [],
        ])->assertForbidden();

        Sanctum::actingAs($this->director);
        $this->postJson('/api/asistencias', ['id_inscripcion' => $this->inscripcionB->id_inscripcion, 'fecha_clase' => '2026-12-14', 'presente' => true])
            ->assertForbidden();

        $this->assertSame(0, Asistencia::count());
    }

    public function test_el_administrador_con_el_area_asistencia_tambien_la_captura(): void
    {
        $conArea = $this->crearAdministrador('conarea', areas: ['asistencia']);
        $sinArea = $this->crearAdministrador('sinarea', areas: ['cursos']);

        $this->actingAs($conArea)->get("/asistencia/tomar?id_curso={$this->cursoB->id_curso}")->assertOk()->assertSee('AlumnoB');
        $this->actingAs($conArea)->post('/asistencia', [
            'id_curso' => $this->cursoB->id_curso, 'fecha_clase' => '2026-12-14',
            'inscripciones' => [$this->inscripcionB->id_inscripcion], 'presentes' => [$this->inscripcionB->id_inscripcion],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Asistencia::count());

        $this->actingAs($sinArea)->get("/asistencia/tomar?id_curso={$this->cursoB->id_curso}")->assertForbidden();
        Sanctum::actingAs($sinArea);
        $this->postJson('/api/asistencias', ['id_inscripcion' => $this->inscripcionB->id_inscripcion, 'fecha_clase' => '2026-12-21', 'presente' => true])
            ->assertForbidden();
    }

    // ------------------------------------------------------------ Menú

    public function test_el_menu_ya_no_muestra_secciones_de_maestro_ni_de_alumno(): void
    {
        $general = $this->crearAdministrador('general', general: true);

        foreach ([$this->director, $general] as $usuario) {
            $this->actingAs($usuario)->get('/dashboard')->assertOk()
                ->assertDontSee('Mis cursos')->assertDontSee('Tomar asistencia')->assertDontSee('Mis alumnos')
                ->assertDontSee('Mi actividad')->assertDontSee('Catálogo de cursos')->assertDontSee('Mis inscripciones')
                ->assertDontSee('Mis pagos')->assertDontSee('Mis reconocimientos');
        }

        // La asistencia sigue en el menú del director y su pantalla lleva a pasar lista.
        $this->actingAs($this->director)->get('/asistencia')->assertOk()
            ->assertSee(route('asistencia.tomar'), false)->assertSee('Tomar asistencia');
    }
}
