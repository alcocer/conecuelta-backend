<?php

namespace Tests\Feature;

use App\Models\CasaCultura;
use App\Models\Municipio;
use App\Models\Tutor;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Municipio del catálogo INEGI (tabla municipio): los formularios lo eligen
 * de una lista, la web y la API guardan la clave (cve_mun), rechazan claves
 * que no existen y muestran el nombre del catálogo.
 */
class MunicipioTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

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

    private function datosTutor(array $cambios = []): array
    {
        return array_merge(['nombre' => 'Rosa', 'apellido_paterno' => 'Pérez', 'telefono1' => '9611234567', 'email' => 'rosa.perez@prueba.test'], $cambios);
    }

    public function test_el_catalogo_tiene_los_124_municipios_de_chiapas(): void
    {
        $this->assertSame(124, Municipio::count());
        $this->assertNull(Municipio::find('095'));
        $this->assertSame('Honduras de la Sierra', Municipio::find('125')->nombre);
        $this->assertSame('Tuxtla Gutiérrez', Municipio::find('101')->nombre);

        // Nombres corregidos (la clave no cambia).
        $this->assertSame('Ángel Albino Corzo', Municipio::find('008')->nombre);
        $this->assertSame('Cintalapa de Figueroa', Municipio::find('017')->nombre);
    }

    public function test_la_lista_va_en_orden_alfabetico_sin_importar_acentos(): void
    {
        $nombres = array_values(Municipio::nombres());

        $this->assertCount(124, $nombres);
        $this->assertSame('Acacoyagua', $nombres[0]);
        // "Ángel" va con la A, no al final.
        $this->assertLessThan(array_search('Arriaga', $nombres), array_search('Ángel Albino Corzo', $nombres));
    }

    public function test_web_guarda_una_clave_valida_y_muestra_el_nombre(): void
    {
        $this->actingAs($this->director)->post('/tutores', $this->datosTutor(['cve_mun' => '019']))
            ->assertSessionHasNoErrors();

        $tutor = Tutor::first();
        $this->assertSame('019', $tutor->cve_mun);
        // La columna de texto anterior se llena con el nombre del catálogo.
        $this->assertSame('Comitán de Domínguez', $tutor->municipio);
        $this->actingAs($this->director)->get("/tutores/{$tutor->id_tutor}")->assertOk()->assertSee('Comitán de Domínguez');

        // Una casa de cultura.
        $this->actingAs($this->admin)->post('/casas-cultura', ['nombre' => 'Casa Nueva', 'cve_mun' => '101'])
            ->assertSessionHasNoErrors();
        $casa = CasaCultura::where('nombre', 'Casa Nueva')->first();
        $this->assertSame(['cve_mun' => '101', 'municipio' => 'Tuxtla Gutiérrez'], $casa->only(['cve_mun', 'municipio']));
        $this->actingAs($this->admin)->get('/casas-cultura')->assertSee('Tuxtla Gutiérrez');

        // Quitar el municipio deja vacías la clave y el texto.
        $this->actingAs($this->admin)->put("/casas-cultura/{$casa->id_casa_cultura}", ['nombre' => 'Casa Nueva', 'cve_mun' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame(['cve_mun' => null, 'municipio' => null], $casa->fresh()->only(['cve_mun', 'municipio']));
    }

    public function test_una_clave_que_no_existe_se_rechaza(): void
    {
        foreach (['095', '999', 'Tuxtla Gutiérrez'] as $clave) {
            $this->actingAs($this->director)->post('/tutores', $this->datosTutor(['cve_mun' => $clave]))
                ->assertSessionHasErrors('cve_mun');

            $this->actingAs($this->admin)->post('/administradores', [
                'nombre' => 'Nuevo', 'apellido_paterno' => 'Admin', 'usuario_login' => 'nuevo.admin',
                'correo_electronico' => 'nuevo.admin@prueba.test', 'contrasena' => 'Correcta-2026',
                'numero_empleado' => 'EMP-NA', 'area' => 'Dirección General', 'cve_mun' => $clave,
            ])->assertSessionHasErrors('cve_mun');
        }

        Sanctum::actingAs($this->director);
        $this->postJson('/api/tutores', $this->datosTutor(['cve_mun' => '095']))
            ->assertStatus(422)->assertJsonValidationErrors('cve_mun');

        $this->assertSame(0, Tutor::count());
        $this->assertFalse(Usuario::where('usuario_login', 'nuevo.admin')->exists());
    }

    public function test_api_guarda_la_clave_y_devuelve_clave_y_nombre(): void
    {
        Sanctum::actingAs($this->director);
        $this->postJson('/api/tutores', $this->datosTutor(['cve_mun' => '102']))
            ->assertCreated()
            ->assertJsonFragment(['cve_mun' => '102', 'nombre_municipio' => 'Tuxtla Chico']);

        Sanctum::actingAs($this->admin);
        $this->putJson("/api/directores/{$this->director->id_usuario}", ['cve_mun' => '078'])->assertOk();
        $this->assertSame('078', $this->director->fresh()->cve_mun);
        $this->getJson("/api/casas-cultura/{$this->casa->id_casa_cultura}")->assertOk()
            ->assertJsonFragment(['nombre_municipio' => null]);

        $this->putJson("/api/directores/{$this->director->id_usuario}", ['cve_mun' => '999'])
            ->assertStatus(422)->assertJsonValidationErrors('cve_mun');
        $this->assertSame('078', $this->director->fresh()->cve_mun);
    }

    public function test_api_lista_el_catalogo_a_usuarios_con_sesion(): void
    {
        $this->getJson('/api/municipios')->assertUnauthorized();

        Sanctum::actingAs($this->director);
        $respuesta = $this->getJson('/api/municipios')->assertOk()->assertJsonCount(124);
        $this->assertSame(['cve_mun' => '001', 'nombre' => 'Acacoyagua'], $respuesta->json(0));
        $respuesta->assertJsonFragment(['cve_mun' => '101', 'nombre' => 'Tuxtla Gutiérrez']);
    }

    public function test_los_formularios_muestran_la_lista_y_el_valor_guardado(): void
    {
        $paginas = [
            [$this->admin, '/administradores/create'],
            [$this->admin, '/directores/create'],
            [$this->admin, '/casas-cultura-nueva'],
            [$this->director, '/maestros-nuevo'],
            [$this->director, '/alumnos-nuevo'],
            [$this->director, '/tutores/create'],
        ];
        foreach ($paginas as [$usuario, $url]) {
            $this->actingAs($usuario)->get($url)->assertOk()
                ->assertSee('<select id="cve_mun" name="cve_mun" data-select-municipio', false)
                ->assertSee('Escribe para buscar el municipio…')
                ->assertSee('data-sin-resultados="No se encontró ningún municipio"', false)
                ->assertSee('<option value="101" >Tuxtla Gutiérrez</option>', false)
                ->assertDontSee('name="municipio"', false);
        }

        // Al editar aparece elegido el municipio guardado.
        $this->casa->update(['cve_mun' => '027']);
        $this->actingAs($this->admin)->get("/casas-cultura/{$this->casa->id_casa_cultura}/editar")->assertOk()
            ->assertSee('<option value="027" selected>Chiapa de Corzo</option>', false);

        // Si la validación falla se conserva lo elegido (old()).
        $this->actingAs($this->admin)->from('/casas-cultura-nueva')
            ->post('/casas-cultura', ['nombre' => '', 'cve_mun' => '019'])->assertSessionHasErrors('nombre');
        $this->actingAs($this->admin)->get('/casas-cultura-nueva')
            ->assertSee('<option value="019" selected>Comitán de Domínguez</option>', false);
    }

    public function test_un_registro_viejo_sin_clave_muestra_su_texto_y_un_aviso_al_editar(): void
    {
        $tutor = $this->crearTutor('Viejo', $this->casa);
        Tutor::whereKey($tutor->id_tutor)->update(['municipio' => 'Ejido La Esperanza', 'cve_mun' => null]);

        $this->assertSame('Ejido La Esperanza', $tutor->fresh()->nombre_municipio);
        $this->actingAs($this->director)->get("/tutores/{$tutor->id_tutor}/edit")->assertOk()
            ->assertSee('Municipio capturado antes: «Ejido La Esperanza»');
    }
}
