<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Maestro;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\AccesoService;
use App\Services\DatosPersonalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Fase 2: CURP con formato oficial, en mayúsculas y único (un solo campo por
 * persona), y correo obligatorio, válido y único para administrador,
 * director, maestro y tutor (no para alumno), en la web y en la API.
 */
class CurpYCorreoTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const CURP_VALIDO = 'GOMC800101HCSRRR09';

    private const CURP_OTRO = 'LOPM900215MCSPRR01';

    private Usuario $admin;

    private Usuario $director;

    private CasaCultura $casa;

    private Tutor $tutor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->admin = $this->crearAdministrador('admin', general: true);
        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
        $this->tutor = $this->crearTutor('TutorDeA', $this->casa);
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
            'numero_empleado' => 'EMP-NUEVO-ADMIN',
            'area' => 'Dirección General',
        ], $cambios);
    }

    private function datosDirector(array $cambios = []): array
    {
        $casaLibre = $this->crearCasa('Casa libre '.uniqid());

        return array_merge([
            'nombre' => 'Nuevo',
            'apellido_paterno' => 'Director',
            'usuario_login' => 'nuevo.director',
            'correo_electronico' => 'nuevo.director@prueba.test',
            'contrasena' => 'Correcta-2026',
            'telefono' => '9610000000',
            'numero_empleado' => 'EMP-NUEVO-DIRECTOR',
            'area' => 'Casa de cultura',
            'id_casa_cultura' => $casaLibre->id_casa_cultura,
        ], $cambios);
    }

    private function datosMaestro(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Nuevo',
            'apellido_paterno' => 'Maestro',
            'usuario_login' => 'nuevo.maestro',
            'correo_electronico' => 'nuevo.maestro@prueba.test',
            'contrasena' => 'Correcta-2026',
            'telefono' => '9610000000',
            'id_casa_cultura' => $this->casa->id_casa_cultura,
        ], $cambios);
    }

    private function datosAlumno(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Nueva',
            'apellido_paterno' => 'Alumna',
            'curp' => self::CURP_VALIDO,
            'id_tutor' => $this->tutor->id_tutor,
            'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => '0',
            'tiene_alergia' => '0',
        ], $cambios);
    }

    private function datosTutor(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Nuevo',
            'apellido_paterno' => 'Tutor',
            'email' => 'nuevo.tutor@prueba.test',
        ], $cambios);
    }

    // ------------------------------------------------------------ Formato CURP

    public function test_web_rechaza_un_curp_sin_el_formato_oficial(): void
    {
        foreach (['GOMC800101HCSRRR0', 'GOMC801301HCSRRR09', 'GBMC800101HCSRRR09', 'GOMC800101HXXRRR09'] as $curp) {
            $this->actingAs($this->admin)->post('/administradores', $this->datosAdministrador(['curp' => $curp]))
                ->assertSessionHasErrors('curp');
        }

        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['curp' => 'GOMC801301HCSRRR09']))
            ->assertSessionHasErrors(['curp' => DatosPersonalesService::MENSAJE_CURP_FORMATO]);

        $this->actingAs($this->director)->post('/tutores', $this->datosTutor(['curp' => 'GOMC801301HCSRRR09']))
            ->assertSessionHasErrors(['curp' => DatosPersonalesService::MENSAJE_CURP_FORMATO]);

        $this->assertDatabaseMissing('usuario', ['usuario_login' => 'nuevo.admin']);
        $this->assertDatabaseMissing('tutor', ['nombre' => 'Nuevo']);
    }

    public function test_api_rechaza_un_curp_sin_el_formato_oficial(): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/directores', $this->datosDirector(['curp' => 'GOMC800101HCSRRR']))
            ->assertStatus(422)->assertJsonValidationErrors('curp');

        Sanctum::actingAs($this->director);
        $this->postJson('/api/maestros', $this->datosMaestro(['curp' => 'GOMC800132HCSRRR09']))
            ->assertStatus(422)->assertJsonPath('errors.curp.0', DatosPersonalesService::MENSAJE_CURP_FORMATO);
        $this->postJson('/api/alumnos', $this->datosAlumno(['curp' => 'XXXX']))
            ->assertStatus(422)->assertJsonValidationErrors('curp');
        $this->postJson('/api/tutores', $this->datosTutor(['curp' => 'GOMC800101ZCSRRR09']))
            ->assertStatus(422)->assertJsonPath('errors.curp.0', DatosPersonalesService::MENSAJE_CURP_FORMATO);
    }

    public function test_el_curp_se_guarda_en_mayusculas_y_sin_espacios(): void
    {
        $this->actingAs($this->admin)->post('/administradores', $this->datosAdministrador(['curp' => '  gomc800101hcsrrr09 ']))
            ->assertSessionHasNoErrors();
        $this->assertSame(self::CURP_VALIDO, Usuario::where('usuario_login', 'nuevo.admin')->value('documento_identidad'));

        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['curp' => strtolower(self::CURP_OTRO)]))
            ->assertSessionHasNoErrors();
        $this->assertTrue(Alumno::where('curp', self::CURP_OTRO)->exists());

        Sanctum::actingAs($this->director);
        $this->postJson('/api/tutores', $this->datosTutor(['curp' => 'peaj850505mcsrrn04']))->assertCreated();
        $this->assertTrue(Tutor::where('curp', 'PEAJ850505MCSRRN04')->exists());
    }

    // -------------------------------------------------- Un solo CURP por persona

    public function test_el_maestro_tiene_un_solo_campo_curp(): void
    {
        $this->actingAs($this->director)->get('/maestros-nuevo')
            ->assertOk()
            ->assertSee('name="curp"', false)
            ->assertDontSee('name="documento_identidad"', false)
            ->assertDontSee('Documento de identidad');

        $this->actingAs($this->director)->post('/maestros', $this->datosMaestro(['curp' => self::CURP_VALIDO]))
            ->assertSessionHasNoErrors();

        $maestro = Maestro::first(['id_maestro', 'curp']);
        $this->assertSame(self::CURP_VALIDO, $maestro->curp);
        $this->assertNull(Usuario::find($maestro->id_maestro)->documento_identidad);
    }

    public function test_admin_y_director_editan_el_curp_en_el_formulario(): void
    {
        $this->director->update(['documento_identidad' => self::CURP_VALIDO]);
        $idDirector = $this->director->id_usuario;

        $this->actingAs($this->admin)->get("/directores/{$idDirector}/edit")
            ->assertOk()
            ->assertSee('<label for="curp">CURP</label>', false)
            ->assertSee('value="'.self::CURP_VALIDO.'"', false)
            ->assertDontSee('Documento de identidad');

        $this->actingAs($this->admin)->get('/administradores/create')
            ->assertOk()->assertSee('name="curp"', false)->assertDontSee('Documento de identidad');

        Sanctum::actingAs($this->admin);
        $this->putJson("/api/directores/{$idDirector}", ['curp' => strtolower(self::CURP_OTRO)])->assertOk();
        $this->assertSame(self::CURP_OTRO, $this->director->fresh()->documento_identidad);
    }

    public function test_un_curp_repetido_entre_personas_se_rechaza(): void
    {
        $maestro = $this->crearMaestro('maestroa', $this->casa);
        $maestro->update(['curp' => self::CURP_VALIDO]);

        // Un director con el CURP de un maestro.
        $this->actingAs($this->admin)->post('/directores', $this->datosDirector(['curp' => self::CURP_VALIDO]))
            ->assertSessionHasErrors(['curp' => AccesoService::MENSAJE_CURP_REPETIDO]);

        // Un alumno con el CURP de un maestro.
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno())
            ->assertSessionHasErrors(['curp' => AccesoService::MENSAJE_CURP_REPETIDO]);

        // Un maestro con el CURP de un administrador.
        $this->admin->update(['documento_identidad' => self::CURP_OTRO]);
        Sanctum::actingAs($this->director);
        $this->postJson('/api/maestros', $this->datosMaestro(['curp' => self::CURP_OTRO]))
            ->assertStatus(422)->assertJsonPath('errors.curp.0', AccesoService::MENSAJE_CURP_REPETIDO);

        // Dos tutores con el mismo CURP.
        $this->crearTutor('OtroTutor', $this->casa, 'PEAJ850505MCSRRN04');
        $this->postJson('/api/tutores', $this->datosTutor(['curp' => 'PEAJ850505MCSRRN04']))
            ->assertStatus(422)->assertJsonValidationErrors('curp');

        // Guardar a la misma persona con su propio CURP sí se permite.
        $this->putJson("/api/maestros/{$maestro->id_maestro}", ['curp' => self::CURP_VALIDO])->assertOk();
    }

    // ---------------------------------------------------------------- Correo

    public function test_web_el_correo_es_obligatorio_al_crear_salvo_en_alumnos(): void
    {
        $sinCorreo = ['correo_electronico' => ''];
        $mensaje = 'El correo electrónico es obligatorio.';

        $this->actingAs($this->admin)->post('/administradores', $this->datosAdministrador($sinCorreo))
            ->assertSessionHasErrors(['correo_electronico' => $mensaje]);
        $this->actingAs($this->admin)->post('/directores', $this->datosDirector($sinCorreo))
            ->assertSessionHasErrors(['correo_electronico' => $mensaje]);
        $this->actingAs($this->director)->post('/maestros', $this->datosMaestro($sinCorreo))
            ->assertSessionHasErrors(['correo_electronico' => $mensaje]);
        $this->actingAs($this->director)->post('/tutores', $this->datosTutor(['email' => '']))
            ->assertSessionHasErrors(['email' => $mensaje]);

        // El alumno se registra sin correo.
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno())
            ->assertSessionHasNoErrors()->assertRedirect(route('alumnos.index'));
    }

    public function test_api_el_correo_es_obligatorio_al_crear_salvo_en_alumnos(): void
    {
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/administradores', $this->datosAdministrador(['correo_electronico' => null]))
            ->assertStatus(422)->assertJsonValidationErrors('correo_electronico');
        $this->postJson('/api/directores', $this->datosDirector(['correo_electronico' => null]))
            ->assertStatus(422)->assertJsonValidationErrors('correo_electronico');

        Sanctum::actingAs($this->director);
        $this->postJson('/api/maestros', $this->datosMaestro(['correo_electronico' => null]))
            ->assertStatus(422)->assertJsonValidationErrors('correo_electronico');
        $this->postJson('/api/tutores', $this->datosTutor(['email' => null]))
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson('/api/alumnos', $this->datosAlumno())->assertCreated();
    }

    public function test_un_registro_viejo_sin_correo_se_puede_ver_y_lo_pide_al_editar(): void
    {
        DB::table('usuario')->where('id_usuario', $this->director->id_usuario)->update(['correo_electronico' => null]);
        $idDirector = $this->director->id_usuario;

        // El registro sin correo sigue abriendo y entrando.
        $this->actingAs($this->admin)->get('/directores')->assertOk();
        $this->actingAs($this->admin)->get("/directores/{$idDirector}/edit")->assertOk();

        // Al editarlo sin correo se pide; con correo se guarda.
        Sanctum::actingAs($this->admin);
        $this->putJson("/api/directores/{$idDirector}", ['nombre' => 'Cambiado'])
            ->assertStatus(422)->assertJsonValidationErrors('correo_electronico');
        $this->putJson("/api/directores/{$idDirector}", ['nombre' => 'Cambiado', 'correo_electronico' => 'directora.nueva@prueba.test'])
            ->assertOk();

        // Lo mismo con un tutor viejo sin correo.
        Sanctum::actingAs($this->director);
        $this->putJson("/api/tutores/{$this->tutor->id_tutor}", ['nombre' => 'TutorDeA', 'apellido_paterno' => 'Prueba'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->actingAs($this->director)->put("/tutores/{$this->tutor->id_tutor}", [
            'nombre' => 'TutorDeA', 'apellido_paterno' => 'Prueba', 'email' => 'tutora@prueba.test',
        ])->assertSessionHasNoErrors();
        $this->assertSame('tutora@prueba.test', $this->tutor->fresh()->email);
    }

    public function test_un_correo_invalido_o_repetido_se_rechaza(): void
    {
        $this->actingAs($this->admin)->post('/administradores', $this->datosAdministrador(['correo_electronico' => 'no-es-correo']))
            ->assertSessionHasErrors(['correo_electronico' => 'El correo electrónico no es válido.']);

        // directora@prueba.test ya es de la directora.
        $this->actingAs($this->admin)->post('/directores', $this->datosDirector(['correo_electronico' => 'directora@prueba.test']))
            ->assertSessionHasErrors(['correo_electronico' => DatosPersonalesService::MENSAJE_CORREO_REPETIDO]);

        Sanctum::actingAs($this->director);
        $this->postJson('/api/maestros', $this->datosMaestro(['correo_electronico' => 'admin@prueba.test']))
            ->assertStatus(422)->assertJsonPath('errors.correo_electronico.0', DatosPersonalesService::MENSAJE_CORREO_REPETIDO);

        $this->postJson('/api/tutores', $this->datosTutor(['email' => 'tutor.uno@prueba.test']))->assertCreated();
        $this->postJson('/api/tutores', $this->datosTutor(['nombre' => 'Otro', 'email' => 'tutor.uno@prueba.test']))
            ->assertStatus(422)->assertJsonPath('errors.email.0', DatosPersonalesService::MENSAJE_CORREO_REPETIDO);
        $this->postJson('/api/tutores', $this->datosTutor(['nombre' => 'Otro', 'email' => 'mal@']))
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }
}
