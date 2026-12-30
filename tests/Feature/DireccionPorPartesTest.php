<?php

namespace Tests\Feature;

use App\Models\CasaCultura;
use App\Models\Usuario;
use App\Services\DireccionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Fase 3: la dirección se captura por partes (Calle, Número de casa, Colonia,
 * Municipio, CP de 5 dígitos y Referencias) para administrador, director,
 * maestro, alumno y casa de cultura, en la web y en la API, y se muestra
 * armada en una línea.
 */
class DireccionPorPartesTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const DIRECCION = [
        'calle' => 'Av. Central Poniente',
        'numero' => '123',
        'colonia' => 'Centro',
        'cve_mun' => '101',
        'cp' => '29000',
        'referencia' => 'Frente al parque',
    ];

    private const ARMADA = 'Av. Central Poniente 123, Col. Centro, Tuxtla Gutiérrez, C.P. 29000';

    private Usuario $admin;

    private Usuario $director;

    private CasaCultura $casa;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->admin = $this->crearAdministrador('admin', general: true);
        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
    }

    private function direccionDe(Usuario $usuario): array
    {
        return $usuario->fresh()->only(array_keys(self::DIRECCION));
    }

    public function test_arma_la_direccion_completa_omitiendo_partes_vacias(): void
    {
        $this->assertSame(self::ARMADA, DireccionService::armar('Av. Central Poniente', '123', 'Centro', 'Tuxtla Gutiérrez', '29000'));
        $this->assertSame('Calle 5, Ocosingo', DireccionService::armar(' Calle 5 ', null, '', 'Ocosingo', null));
        $this->assertSame('', DireccionService::armar(null, null, null, null, null));
    }

    public function test_los_formularios_piden_la_direccion_por_partes(): void
    {
        $paginas = [
            [$this->admin, '/administradores/create'],
            [$this->admin, '/directores/create'],
            [$this->admin, '/casas-cultura-nueva'],
            [$this->director, '/maestros-nuevo'],
            [$this->director, '/alumnos-nuevo'],
        ];

        foreach ($paginas as [$usuario, $url]) {
            $respuesta = $this->actingAs($usuario)->get($url)->assertOk();
            foreach (['calle', 'numero', 'colonia', 'cve_mun', 'referencia'] as $campo) {
                $respuesta->assertSee('name="'.$campo.'"', false);
            }
            $respuesta->assertSee('Número de casa')->assertSee('Referencias')
                ->assertDontSee('name="direccion"', false);
        }

        $this->actingAs($this->admin)->get('/casas-cultura-nueva')->assertSee('name="codigo_postal"', false);
        $this->actingAs($this->director)->get('/alumnos-nuevo')->assertSee('name="cp"', false);
    }

    public function test_web_guarda_la_direccion_de_cada_persona_y_la_muestra_armada(): void
    {
        // Director (lo registra el administrador en una casa sin director).
        $casaLibre = $this->crearCasa('Casa libre');
        $this->actingAs($this->admin)->post('/directores', self::DIRECCION + [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Director', 'usuario_login' => 'nuevo.director',
            'correo_electronico' => 'nuevo.director@prueba.test', 'contrasena' => 'Correcta-2026', 'telefono' => '9610000000',
            'numero_empleado' => 'EMP-ND', 'area' => 'Casa de cultura',
            'id_casa_cultura' => $casaLibre->id_casa_cultura,
        ])->assertSessionHasNoErrors();
        $this->assertSame(self::DIRECCION, $this->direccionDe(Usuario::where('usuario_login', 'nuevo.director')->first()));

        // Administrador.
        $this->actingAs($this->admin)->post('/administradores', self::DIRECCION + [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Admin', 'usuario_login' => 'nuevo.admin',
            'correo_electronico' => 'nuevo.admin@prueba.test', 'contrasena' => 'Correcta-2026', 'telefono' => '9610000000',
            'numero_empleado' => 'EMP-NA', 'area' => 'Dirección General',
        ])->assertSessionHasNoErrors();
        $this->assertSame(self::DIRECCION, $this->direccionDe(Usuario::where('usuario_login', 'nuevo.admin')->first()));

        // Maestro.
        $this->actingAs($this->director)->post('/maestros', self::DIRECCION + [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Maestro', 'usuario_login' => 'nuevo.maestro',
            'correo_electronico' => 'nuevo.maestro@prueba.test', 'contrasena' => 'Correcta-2026', 'telefono' => '9610000000',
            'id_casa_cultura' => $this->casa->id_casa_cultura,
        ])->assertSessionHasNoErrors();
        $maestro = Usuario::where('usuario_login', 'nuevo.maestro')->first();
        $this->assertSame(self::DIRECCION, $this->direccionDe($maestro));
        $this->actingAs($this->director)->get("/maestros/{$maestro->id_usuario}")
            ->assertOk()->assertSee(self::ARMADA)->assertSee('Frente al parque');

        // Alumno.
        $tutor = $this->crearTutor('TutorDeA', $this->casa);
        $this->actingAs($this->director)->post('/alumnos', self::DIRECCION + [
            'nombre' => 'Nueva', 'apellido_paterno' => 'Alumna', 'curp' => 'GOMC800101HCSRRR09', 'id_tutor' => $tutor->id_tutor,
            'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => '0', 'tiene_alergia' => '0', 
        ])->assertSessionHasNoErrors();
        $alumno = Usuario::where('rol', 'ALUMNO')->first();
        $this->assertSame(self::DIRECCION, $this->direccionDe($alumno));
        $this->actingAs($this->director)->get("/alumnos/{$alumno->id_usuario}")
            ->assertOk()->assertSee(self::ARMADA)->assertSee('Frente al parque');
    }

    public function test_api_guarda_y_edita_la_direccion_por_partes(): void
    {
        Sanctum::actingAs($this->admin);
        $this->putJson("/api/directores/{$this->director->id_usuario}", ['colonia' => 'San Roque', 'cp' => '29010'])->assertOk();
        $this->assertSame(['colonia' => 'San Roque', 'cp' => '29010'], $this->director->fresh()->only(['colonia', 'cp']));

        $this->postJson('/api/administradores', self::DIRECCION + [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Admin', 'usuario_login' => 'api.admin',
            'correo_electronico' => 'api.admin@prueba.test', 'contrasena' => 'Correcta-2026', 'telefono' => '9610000000',
            'numero_empleado' => 'EMP-AA', 'area' => 'Dirección General',
        ])->assertCreated();
        $this->assertSame(self::DIRECCION, $this->direccionDe(Usuario::where('usuario_login', 'api.admin')->first()));

        Sanctum::actingAs($this->director);
        $maestro = $this->crearMaestro('maestroa', $this->casa);
        $this->putJson("/api/maestros/{$maestro->id_maestro}", self::DIRECCION)->assertOk();
        $this->assertSame(self::DIRECCION, $this->direccionDe($maestro->usuario));
    }

    public function test_la_casa_guarda_su_direccion_por_partes(): void
    {
        $direccionCasa = ['codigo_postal' => '29200'] + array_diff_key(self::DIRECCION, ['cp' => true]);

        $this->actingAs($this->admin)->post('/casas-cultura', ['nombre' => 'Casa Nueva'] + $direccionCasa)
            ->assertSessionHasNoErrors();
        $casa = CasaCultura::where('nombre', 'Casa Nueva')->first();
        $this->assertSame($direccionCasa, $casa->only(array_keys($direccionCasa)));

        $this->actingAs($this->admin)->get("/casas-cultura/{$casa->id_casa_cultura}")
            ->assertOk()->assertSee('Av. Central Poniente 123, Col. Centro, Tuxtla Gutiérrez, C.P. 29200');

        // El director edita la dirección de su casa por la API.
        Sanctum::actingAs($this->director);
        $this->putJson("/api/casas-cultura/{$this->casa->id_casa_cultura}", ['nombre' => 'Casa A', 'calle' => 'Calle Real', 'codigo_postal' => '29000'])
            ->assertOk();
        $this->assertSame('Calle Real', $this->casa->fresh()->calle);
    }

    public function test_el_codigo_postal_debe_tener_5_digitos(): void
    {
        $mensaje = 'El campo código postal debe tener 5 dígitos.';
        $tutor = $this->crearTutor('TutorOtra', $this->casa);
        $alumno = $this->crearAlumno('Otra', $this->casa, $tutor, 'LOPM900215MCSPRR01');

        foreach (['2900', '290001', '29a00'] as $cp) {
            $this->actingAs($this->director)->put("/alumnos/{$alumno->id_alumno}", [
                'nombre' => 'Otra', 'apellido_paterno' => 'Alumna', 'curp' => 'LOPM900215MCSPRR01',
                'id_tutor' => $tutor->id_tutor, 'cp' => $cp,
            ])->assertSessionHasErrors(['cp' => $mensaje]);
        }

        Sanctum::actingAs($this->admin);
        $this->putJson("/api/directores/{$this->director->id_usuario}", ['cp' => '123'])
            ->assertStatus(422)->assertJsonPath('errors.cp.0', $mensaje);
        $this->putJson("/api/casas-cultura/{$this->casa->id_casa_cultura}", ['nombre' => 'Casa A', 'codigo_postal' => '1234567'])
            ->assertStatus(422)->assertJsonPath('errors.codigo_postal.0', $mensaje);
    }
}
