<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Tutor;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * El grupo indígena del alumno se elige de una lista (Alumno::GRUPOS_INDIGENAS)
 * en lugar de escribirse a mano, en web y API. Los valores viejos capturados
 * como texto libre se conservan al editar.
 */
class GrupoIndigenaTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private Usuario $director;

    private CasaCultura $casa;

    private Tutor $tutor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
        $this->tutor = $this->crearTutor('Tutor', $this->casa);
    }

    private function datosAlumno(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Sofia', 'apellido_paterno' => 'Ramirez', 'curp' => 'RACS120310MCSMRF01',
            'id_tutor' => $this->tutor->id_tutor, 'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => '0', 'tiene_alergia' => '0',
        ], $cambios);
    }

    public function test_el_formulario_muestra_la_lista_de_grupos(): void
    {
        $pagina = $this->actingAs($this->director)->get('/alumnos-nuevo')->assertOk();

        $pagina->assertSee('<select id="grupo_indigena" name="grupo_indigena">', false)
            ->assertDontSee('<input type="text" id="grupo_indigena"', false);
        foreach (['Ninguno', 'Tseltal', 'Tsotsil', 'Chol', 'Zoque', 'Tojolabal', 'Mame', 'Kakchiquel', 'Lacandón', 'Mocho', 'Jacalteco', 'Chuj', 'Kanjobal'] as $grupo) {
            $pagina->assertSee(">{$grupo}</option>", false);
        }
        // Por defecto queda "Ninguno".
        $pagina->assertSee('<option value="NINGUNO" selected>Ninguno</option>', false);
    }

    public function test_guarda_el_grupo_elegido_en_mayusculas(): void
    {
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['grupo_indigena' => 'LACANDÓN']))
            ->assertSessionHasNoErrors();
        $this->assertSame('LACANDÓN', Alumno::where('curp', 'RACS120310MCSMRF01')->value('grupo_indigena'));

        // La API acepta el nombre en cualquier forma de mayúsculas.
        Sanctum::actingAs($this->director);
        $this->postJson('/api/alumnos', $this->datosAlumno(['curp' => 'GOMC800101HCSRRR09', 'grupo_indigena' => 'Tsotsil']))->assertCreated();
        $this->assertSame('TSOTSIL', Alumno::where('curp', 'GOMC800101HCSRRR09')->value('grupo_indigena'));
    }

    public function test_un_grupo_fuera_de_la_lista_se_rechaza(): void
    {
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['grupo_indigena' => 'Maya']))
            ->assertSessionHasErrors('grupo_indigena');

        Sanctum::actingAs($this->director);
        $this->postJson('/api/alumnos', $this->datosAlumno(['grupo_indigena' => 'Inventado']))
            ->assertStatus(422)->assertJsonValidationErrors('grupo_indigena');

        $this->assertSame(0, Alumno::count());
    }

    public function test_al_editar_se_conserva_un_valor_viejo_pero_no_se_acepta_otro_nuevo(): void
    {
        $alumno = $this->crearAlumno('Viejo', $this->casa, $this->tutor, 'RACS120310MCSMRF01');
        $alumno->update(['grupo_indigena' => 'NAHUA']);

        // El formulario muestra el valor anterior como opción elegida.
        $this->actingAs($this->director)->get("/alumnos/{$alumno->id_alumno}/editar")->assertOk()
            ->assertSee('<option value="NAHUA" selected>NAHUA (valor anterior)</option>', false);

        $datos = ['nombre' => 'Viejo', 'apellido_paterno' => 'Prueba', 'curp' => 'RACS120310MCSMRF01', 'fecha_nacimiento' => '2012-03-10', 'id_tutor' => $this->tutor->id_tutor];
        $this->put("/alumnos/{$alumno->id_alumno}", $datos + ['grupo_indigena' => 'NAHUA'])->assertSessionHasNoErrors();
        $this->assertSame('NAHUA', $alumno->fresh()->grupo_indigena);

        $this->put("/alumnos/{$alumno->id_alumno}", $datos + ['grupo_indigena' => 'MAYA'])->assertSessionHasErrors('grupo_indigena');
        $this->put("/alumnos/{$alumno->id_alumno}", $datos + ['grupo_indigena' => 'CHOL'])->assertSessionHasNoErrors();
        $this->assertSame('CHOL', $alumno->fresh()->grupo_indigena);
    }

    public function test_la_casilla_de_enfermedad_ya_no_desplaza_el_cuadro(): void
    {
        $html = $this->actingAs($this->director)->get('/alumnos-nuevo')->assertOk()->getContent();

        $this->assertStringNotContainsString('style="margin-top:8px;"', $html);
        $this->assertStringContainsString('class="!w-4 !h-4 !p-0 !m-0 shrink-0 accent-primario cursor-pointer"', $html);
    }
}
