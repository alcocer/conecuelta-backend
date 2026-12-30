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
 * Grupo indígena "Otro" con su campo "Especificar", y teléfonos según el
 * perfil: opcionales para alumno y tutor, obligatorios para administrador,
 * director y maestro.
 */
class GrupoIndigenaOtroYTelefonosTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private Usuario $general;

    private Usuario $director;

    private CasaCultura $casa;

    private Tutor $tutor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->general = $this->crearAdministrador('general', general: true);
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

    // ------------------------------------------- Grupo indígena "Otro"

    public function test_otro_es_la_ultima_opcion_y_el_formulario_trae_especificar(): void
    {
        $this->assertSame('NINGUNO', array_key_first(Alumno::GRUPOS_INDIGENAS));
        $this->assertSame('OTRO', array_key_last(Alumno::GRUPOS_INDIGENAS));
        $this->assertCount(14, Alumno::GRUPOS_INDIGENAS);

        $this->actingAs($this->director)->get('/alumnos-nuevo')->assertOk()
            ->assertSee('<option value="OTRO" >Otro</option>', false)
            ->assertSee('name="grupo_indigena_otro"', false)->assertSee('Especificar');
    }

    public function test_otro_exige_especificar_y_lo_guarda_con_mayuscula_inicial(): void
    {
        // Web: sin "Especificar" se rechaza.
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['grupo_indigena' => 'OTRO']))
            ->assertSessionHasErrors(['grupo_indigena_otro' => 'Especifica el grupo indígena.']);
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['grupo_indigena' => 'OTRO', 'grupo_indigena_otro' => str_repeat('a', 101)]))
            ->assertSessionHasErrors('grupo_indigena_otro');

        // Con él se guarda, con la primera letra en mayúscula.
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['grupo_indigena' => 'OTRO', 'grupo_indigena_otro' => '  akateko ']))
            ->assertSessionHasNoErrors();
        $alumno = Alumno::where('curp', 'RACS120310MCSMRF01')->sole();
        $this->assertSame('OTRO', $alumno->grupo_indigena);
        $this->assertSame('Akateko', $alumno->grupo_indigena_otro);
        $this->assertSame('Otro: Akateko', $alumno->grupoIndigenaTexto()); // texto que usan la ficha y el PDF

        // Ficha: "Otro: Akateko". Al editar, el campo aparece ya lleno.
        $this->actingAs($this->director)->get("/alumnos/{$alumno->id_alumno}")->assertOk()->assertSee('Otro: Akateko');
        $this->actingAs($this->director)->get("/alumnos/{$alumno->id_alumno}/editar")->assertOk()
            ->assertSee('value="Akateko"', false)->assertSee('id="grupo_indigena_otro_caja" style="margin-top:10px;" >', false);
        $this->actingAs($this->director)->get('/alumnos-nuevo')->assertSee('id="grupo_indigena_otro_caja" style="margin-top:10px;"  hidden', false);

        // Al elegir otra opción, "Especificar" se guarda vacío.
        $this->actingAs($this->director)->put("/alumnos/{$alumno->id_alumno}", $this->datosAlumno(['grupo_indigena' => 'CHOL', 'grupo_indigena_otro' => 'Akateko']))
            ->assertSessionHasNoErrors();
        $this->assertSame('CHOL', $alumno->fresh()->grupo_indigena);
        $this->assertNull($alumno->fresh()->grupo_indigena_otro);

        // API: igual.
        Sanctum::actingAs($this->director);
        $this->postJson('/api/alumnos', $this->datosAlumno(['curp' => 'GOMC800101HCSRRR09', 'grupo_indigena' => 'otro']))
            ->assertStatus(422)->assertJsonValidationErrors('grupo_indigena_otro');
        $this->postJson('/api/alumnos', $this->datosAlumno(['curp' => 'GOMC800101HCSRRR09', 'grupo_indigena' => 'otro', 'grupo_indigena_otro' => 'chuj de guatemala']))
            ->assertCreated()->assertJsonPath('grupo_indigena', 'OTRO')->assertJsonPath('grupo_indigena_otro', 'Chuj de guatemala');
        $id = Alumno::where('curp', 'GOMC800101HCSRRR09')->value('id_alumno');
        $this->putJson("/api/alumnos/{$id}", ['id_tutor' => $this->tutor->id_tutor, 'curp' => 'GOMC800101HCSRRR09', 'grupo_indigena' => 'NINGUNO'])->assertOk()
            ->assertJsonPath('grupo_indigena_otro', null);
    }

    public function test_las_estadisticas_agrupan_todos_los_otro_en_una_fila(): void
    {
        foreach (['Akateko', 'Chuj de guatemala', 'Q\'anjob\'al'] as $i => $texto) {
            $alumno = $this->crearAlumno('Alumno'.$i, $this->casa, $this->tutor, sprintf('AAAA00010%dHCSXXX0%d', $i, $i));
            $alumno->update(['grupo_indigena' => 'OTRO', 'grupo_indigena_otro' => $texto]);
        }

        // Misma consulta que la vista vw_alumnos_por_grupo_indigena.
        $filas = \DB::select('SELECT a.grupo_indigena, COUNT(*) AS total_alumnos FROM alumno a GROUP BY a.grupo_indigena');
        $this->assertCount(1, $filas);
        $this->assertSame('OTRO', $filas[0]->grupo_indigena);
        $this->assertSame(3, (int) $filas[0]->total_alumnos);
    }

    // ------------------------------------------- Teléfonos

    public function test_alumno_y_tutor_se_dan_de_alta_sin_telefonos(): void
    {
        $this->actingAs($this->director)->get('/alumnos-nuevo')->assertOk()
            ->assertDontSee('name="telefono_1" value="" maxlength="10" inputmode="numeric" pattern="[0-9]{10}" title="Debe contener exactamente 10 números" oninput="this.value = this.value.replace(/[^0-9]/g, \'\').slice(0, 10)" required', false);

        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno())->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post('/tutores', ['nombre' => 'Nuevo', 'apellido_paterno' => 'Tutor', 'email' => 'nuevo.tutor@prueba.test'])
            ->assertSessionHasNoErrors();

        Sanctum::actingAs($this->director);
        $this->postJson('/api/alumnos', $this->datosAlumno(['curp' => 'GOMC800101HCSRRR09']))->assertCreated();
        $this->postJson('/api/tutores', ['nombre' => 'Otro', 'apellido_paterno' => 'Tutor', 'email' => 'otro.tutor@prueba.test'])->assertCreated();

        // Si se escriben, deben tener 10 dígitos.
        $this->postJson('/api/alumnos', $this->datosAlumno(['curp' => 'LOPM900215MCSPRR01', 'telefono_1' => '123']))
            ->assertStatus(422)->assertJsonValidationErrors('telefono_1');
        $this->postJson('/api/tutores', ['nombre' => 'Tercer', 'apellido_paterno' => 'Tutor', 'email' => 'tercer.tutor@prueba.test', 'telefono1' => '123'])
            ->assertStatus(422)->assertJsonValidationErrors('telefono1');
    }

    public function test_administrador_director_y_maestro_sin_telefono_se_rechazan(): void
    {
        $comunes = ['apellido_paterno' => 'Nuevo', 'contrasena' => 'Correcta-2026', 'numero_empleado' => 'EMP-X', 'area' => 'Área'];
        $admin = $comunes + ['nombre' => 'Admin', 'usuario_login' => 'nuevo.admin', 'correo_electronico' => 'nuevo.admin@prueba.test'];
        $director = $comunes + ['nombre' => 'Director', 'usuario_login' => 'nuevo.director', 'correo_electronico' => 'nuevo.director@prueba.test',
            'id_casa_cultura' => $this->crearCasa('Casa libre')->id_casa_cultura];
        $maestro = ['nombre' => 'Maestro', 'apellido_paterno' => 'Nuevo', 'usuario_login' => 'nuevo.maestro', 'contrasena' => 'Correcta-2026',
            'correo_electronico' => 'nuevo.maestro@prueba.test', 'id_casa_cultura' => $this->casa->id_casa_cultura];

        // El campo está marcado como obligatorio.
        $this->actingAs($this->general)->get('/administradores/create')->assertOk()->assertSee('Teléfono *');
        $this->actingAs($this->director)->get('/maestros-nuevo')->assertOk()->assertSee('Teléfono *');

        // Web.
        $this->actingAs($this->general)->post('/administradores', $admin)->assertSessionHasErrors('telefono');
        $this->actingAs($this->general)->post('/directores', $director)->assertSessionHasErrors('telefono');
        $this->actingAs($this->director)->post('/maestros', $maestro)->assertSessionHasErrors('telefono');
        $this->actingAs($this->director)->post('/maestros', $maestro + ['telefono' => '12345'])->assertSessionHasErrors('telefono');

        // API.
        Sanctum::actingAs($this->general);
        $this->postJson('/api/administradores', $admin)->assertStatus(422)->assertJsonValidationErrors('telefono');
        $this->postJson('/api/directores', $director)->assertStatus(422)->assertJsonValidationErrors('telefono');
        Sanctum::actingAs($this->director);
        $this->postJson('/api/maestros', $maestro)->assertStatus(422)->assertJsonValidationErrors('telefono');

        $this->assertSame(0, Usuario::whereIn('usuario_login', ['nuevo.admin', 'nuevo.director', 'nuevo.maestro'])->count());

        // Con teléfono sí.
        $this->postJson('/api/maestros', $maestro + ['telefono' => '9611234567'])->assertCreated();
    }

    public function test_un_registro_viejo_sin_telefono_se_ve_y_lo_pide_al_editar(): void
    {
        $maestro = $this->crearMaestro('maestro.viejo', $this->casa);
        $maestro->usuario->forceFill(['telefono' => null])->save();

        $this->actingAs($this->director)->get("/maestros/{$maestro->id_maestro}")->assertOk();
        $this->actingAs($this->director)->get('/maestros')->assertOk()->assertSee('maestro.viejo');

        // La API, aunque acepta cambios parciales, se lo pide.
        Sanctum::actingAs($this->director);
        $this->putJson("/api/maestros/{$maestro->id_maestro}", ['especialidad_artistica' => 'Danza'])
            ->assertStatus(422)->assertJsonValidationErrors('telefono');
        $this->putJson("/api/maestros/{$maestro->id_maestro}", ['especialidad_artistica' => 'Danza', 'telefono' => '9611234567'])->assertOk();

        // Con teléfono ya guardado, un cambio parcial por API no lo tiene que repetir, pero no lo puede borrar.
        $this->putJson("/api/maestros/{$maestro->id_maestro}", ['especialidad_artistica' => 'Teatro'])->assertOk();
        $this->putJson("/api/maestros/{$maestro->id_maestro}", ['telefono' => ''])->assertStatus(422)->assertJsonValidationErrors('telefono');
        $this->assertSame('9611234567', $maestro->usuario->fresh()->telefono);
    }
}
