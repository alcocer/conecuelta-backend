<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Tutor;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Normalización del alumno: el nombre del tutor sale de la tabla tutor (con
 * el parentesco del alumno) y las enfermedades y alergias se guardan por
 * separado, como datos de salud que solo se ven en la ficha.
 */
class AlumnoTutorYSaludTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const CURP = 'RACS120310MCSMRF01';

    private Usuario $director;

    private Usuario $directorB;

    private CasaCultura $casa;

    private Tutor $tutor;

    private Curso $curso;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
        $this->directorB = $this->crearDirector('directorb', $this->crearCasa('Casa B'))->usuario;
        $this->tutor = $this->crearTutor('María', $this->casa);
        $this->tutor->update(['apellido_paterno' => 'López', 'apellido_materno' => 'Pérez']);
        $this->curso = $this->crearCurso('Pintura', $this->casa, $this->crearMaestro('maestroa', $this->casa));
    }

    private function datosAlumno(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Sofia', 'apellido_paterno' => 'Ramirez', 'curp' => self::CURP,
            'id_tutor' => $this->tutor->id_tutor, 'parentesco_tutor' => 'MADRE',
            'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => '0', 'tiene_alergia' => '0',
        ], $cambios);
    }

    private function alumno(): Alumno
    {
        return Alumno::where('curp', self::CURP)->sole();
    }

    // ------------------------------------------------- Tutor

    public function test_el_alumno_se_da_de_alta_sin_el_nombre_del_tutor_y_la_ficha_lo_muestra_con_su_parentesco(): void
    {
        $this->actingAs($this->director)->get('/alumnos-nuevo')->assertOk()
            ->assertDontSee('name="nombre_padre_madre_tutor"', false)->assertDontSee('Nombre del padre, madre o tutor')
            ->assertSee('name="parentesco_tutor"', false)->assertSee('name="id_tutor"', false);

        // Si llega el nombre en texto, se ignora.
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['nombre_padre_madre_tutor' => 'Otra Persona']))
            ->assertSessionHasNoErrors();
        $alumno = $this->alumno();
        $this->assertNull($alumno->nombre_padre_madre_tutor);
        $this->assertSame('MADRE', $alumno->parentesco_tutor);

        $this->actingAs($this->director)->get("/alumnos/{$alumno->id_alumno}")->assertOk()->assertSee('María López Pérez (Madre)');
        $this->actingAs($this->director)->get('/alumnos')->assertOk()->assertSee('María López Pérez (Madre)');
        $inscripcion = $this->crearInscripcion($alumno, $this->curso, 'F-1');
        $html = view('inscripciones.comprobante', ['inscripcion' => $inscripcion->fresh(['alumno.usuario', 'alumno.tutor', 'curso.casaCultura', 'curso.maestro.usuario', 'pagos'])])->render();
        $this->assertStringContainsString('María López Pérez', $html);
        $this->assertStringContainsString('Madre', $html);
        $this->assertStringNotContainsString('Otra Persona', $html);

        // API: no acepta ni devuelve el nombre en texto; devuelve el tutor con su nombre y el parentesco.
        Sanctum::actingAs($this->director);
        $this->postJson('/api/alumnos', $this->datosAlumno([
            'curp' => 'GOMC800101HCSRRR09', 'parentesco_tutor' => 'PADRE', 'nombre_padre_madre_tutor' => 'Otra Persona',
            'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => false, 'tiene_alergia' => false,
        ]))->assertCreated()
            ->assertJsonMissingPath('nombre_padre_madre_tutor')
            ->assertJsonPath('tutor.nombre_completo', 'María López Pérez')
            ->assertJsonPath('tutor.parentesco_tutor', 'PADRE');
        $this->assertNull(Alumno::where('curp', 'GOMC800101HCSRRR09')->value('nombre_padre_madre_tutor'));
        $this->getJson("/api/alumnos/{$alumno->id_alumno}")->assertOk()
            ->assertJsonMissingPath('nombre_padre_madre_tutor')->assertJsonPath('tutor.parentesco_tutor', 'MADRE');
        $this->getJson('/api/alumnos')->assertOk()->assertJsonMissingPath('0.nombre_padre_madre_tutor')
            ->assertJsonPath('0.tutor.nombre_completo', 'María López Pérez');
    }

    // ------------------------------------------------- Enfermedades y alergias

    public function test_si_sin_especificar_se_rechaza_en_web_y_api(): void
    {
        $this->actingAs($this->director)->get('/alumnos-nuevo')->assertOk()
            ->assertSee('¿Tiene alguna enfermedad?')->assertSee('¿Tiene alguna alergia?')
            ->assertSee('Especificar enfermedades')->assertSee('Especificar alergias')
            ->assertSee('name="tiene_enfermedad" value="1"', false)->assertSee('name="tiene_alergia" value="0"', false);

        // Las dos preguntas son obligatorias al dar de alta.
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['tiene_enfermedad' => null, 'tiene_alergia' => null]))
            ->assertSessionHasErrors([
                'tiene_enfermedad' => 'Indique si el alumno tiene alguna enfermedad.',
                'tiene_alergia' => 'Indique si el alumno tiene alguna alergia.',
            ]);
        // "Sí" sin especificar.
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['tiene_enfermedad' => '1', 'enfermedades' => '']))
            ->assertSessionHasErrors(['enfermedades' => 'Especifique las enfermedades.']);
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['tiene_alergia' => '1']))
            ->assertSessionHasErrors(['alergias' => 'Especifique las alergias.']);
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno(['tiene_alergia' => '1', 'alergias' => str_repeat('a', 256)]))
            ->assertSessionHasErrors('alergias');

        Sanctum::actingAs($this->director);
        $this->postJson('/api/alumnos', $this->datosAlumno(['tiene_enfermedad' => true, 'tiene_alergia' => true]))
            ->assertStatus(422)->assertJsonValidationErrors(['enfermedades', 'alergias']);
        $this->postJson('/api/alumnos', Arr::except($this->datosAlumno(), ['tiene_enfermedad', 'tiene_alergia']))
            ->assertStatus(422)->assertJsonValidationErrors(['tiene_enfermedad', 'tiene_alergia']);
        $this->assertSame(0, Alumno::count());

        // Con lo especificado se guarda.
        $this->postJson('/api/alumnos', $this->datosAlumno(['tiene_enfermedad' => true, 'enfermedades' => ' Asma ', 'tiene_alergia' => true, 'alergias' => 'Penicilina']))
            ->assertCreated()->assertJsonPath('enfermedades', 'Asma')->assertJsonPath('alergias', 'Penicilina')
            ->assertJsonPath('tiene_alergia', true);
    }

    public function test_no_guarda_vacio_aunque_se_envie_texto(): void
    {
        $this->actingAs($this->director)->post('/alumnos', $this->datosAlumno([
            'tiene_enfermedad' => '0', 'enfermedades' => 'Asma', 'tiene_alergia' => '0', 'alergias' => 'Polen',
        ]))->assertSessionHasNoErrors();
        $alumno = $this->alumno();
        $this->assertFalse($alumno->tiene_enfermedad);
        $this->assertNull($alumno->enfermedades);
        $this->assertFalse($alumno->tiene_alergia);
        $this->assertNull($alumno->alergias);
        $this->actingAs($this->director)->get("/alumnos/{$alumno->id_alumno}")->assertOk()
            ->assertSeeInOrder(['Enfermedades:', 'Ninguna', 'Alergias:', 'Ninguna']);

        // Al pasar de Sí a No, lo especificado se borra (web y API).
        $alumno->update(['tiene_alergia' => true, 'alergias' => 'Polen']);
        $this->actingAs($this->director)->put("/alumnos/{$alumno->id_alumno}", $this->datosAlumno(['tiene_alergia' => '0', 'alergias' => 'Polen']))
            ->assertSessionHasNoErrors();
        $this->assertNull($alumno->fresh()->alergias);
        $alumno->update(['tiene_enfermedad' => true, 'enfermedades' => 'Asma']);
        Sanctum::actingAs($this->director);
        $this->putJson("/api/alumnos/{$alumno->id_alumno}", ['curp' => self::CURP, 'tiene_enfermedad' => false, 'enfermedades' => 'Asma'])
            ->assertOk()->assertJsonPath('enfermedades', null)->assertJsonPath('tiene_enfermedad', false);
        // Lo especificado sin la respuesta se valida con la respuesta que ya tiene (Sí).
        $alumno->refresh()->update(['tiene_enfermedad' => true, 'enfermedades' => 'Asma']);
        $this->putJson("/api/alumnos/{$alumno->id_alumno}", ['curp' => self::CURP, 'enfermedades' => ''])
            ->assertStatus(422)->assertJsonValidationErrors('enfermedades');
    }

    public function test_un_alumno_viejo_con_alergia_sin_registrar_muestra_sin_registrar_y_se_le_pide_al_editar(): void
    {
        $alumno = $this->crearAlumno('Viejo', $this->casa, $this->tutor, self::CURP);
        $alumno->forceFill(['tiene_alergia' => null, 'alergias' => null])->save();

        $this->actingAs($this->director)->get("/alumnos/{$alumno->id_alumno}")->assertOk()
            ->assertSeeInOrder(['Alergias:', 'Sin registrar']);

        // En el formulario la pregunta aparece sin respuesta marcada.
        $formulario = $this->actingAs($this->director)->get("/alumnos/{$alumno->id_alumno}/editar")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="tiene_enfermedad" value="0"[^>]*checked/', $formulario);
        $this->assertDoesNotMatchRegularExpression('/name="tiene_alergia" value="[01]"[^>]*checked/', $formulario);

        // Al editar se pide (web y API, aunque la API acepte cambios parciales).
        $datos = Arr::except($this->datosAlumno(['nombre' => 'Viejo']), ['tiene_enfermedad', 'tiene_alergia']);
        $this->actingAs($this->director)->put("/alumnos/{$alumno->id_alumno}", $datos)
            ->assertSessionHasErrors(['tiene_alergia' => 'Indique si el alumno tiene alguna alergia.'])
            ->assertSessionDoesntHaveErrors('tiene_enfermedad');
        Sanctum::actingAs($this->director);
        $this->putJson("/api/alumnos/{$alumno->id_alumno}", ['curp' => self::CURP, 'escolaridad' => 'Primaria'])
            ->assertStatus(422)->assertJsonValidationErrors('tiene_alergia')->assertJsonMissingValidationErrors('tiene_enfermedad');
        $this->putJson("/api/alumnos/{$alumno->id_alumno}", ['curp' => self::CURP, 'fecha_nacimiento' => '2012-05-10', 'tiene_alergia' => true, 'alergias' => 'Nueces'])->assertOk();
        $this->assertSame('Nueces', $alumno->fresh()->alergias);
    }

    // ------------------------------------------------- Quién ve los datos de salud

    public function test_un_director_de_otra_casa_no_ve_los_datos_de_salud_y_los_listados_no_los_incluyen(): void
    {
        $alumno = $this->crearAlumno('Sofia', $this->casa, $this->tutor, self::CURP);
        $alumno->update(['tiene_enfermedad' => true, 'enfermedades' => 'Asma', 'tiene_alergia' => true, 'alergias' => 'Penicilina']);
        $inscripcion = $this->crearInscripcion($alumno, $this->curso, 'F-1');

        // Otra casa: ni la ficha ni la API ni el comprobante.
        $this->actingAs($this->directorB)->get("/alumnos/{$alumno->id_alumno}")->assertForbidden();
        $this->actingAs($this->directorB)->get("/inscripciones/{$inscripcion->id_inscripcion}/comprobante")->assertForbidden();
        $this->actingAs($this->directorB)->get('/alumnos')->assertOk()->assertDontSee('Penicilina')->assertDontSee('Sofia');
        Sanctum::actingAs($this->directorB);
        $this->getJson("/api/alumnos/{$alumno->id_alumno}")->assertForbidden()->assertJsonMissing(['alergias' => 'Penicilina']);

        // Su casa: la ficha sí los muestra; los listados no.
        $this->actingAs($this->director)->get("/alumnos/{$alumno->id_alumno}")->assertOk()->assertSee('Asma')->assertSee('Penicilina');
        $this->actingAs($this->director)->get('/alumnos')->assertOk()->assertSee('Sofia')->assertDontSee('Penicilina')->assertDontSee('Asma');
        Sanctum::actingAs($this->director);
        $this->getJson("/api/alumnos/{$alumno->id_alumno}")->assertOk()->assertJsonPath('alergias', 'Penicilina')->assertJsonPath('enfermedades', 'Asma');
        $this->getJson('/api/alumnos')->assertOk()->assertJsonPath('0.curp', self::CURP)
            ->assertJsonMissingPath('0.alergias')->assertJsonMissingPath('0.enfermedades')->assertJsonMissingPath('0.tiene_alergia')
            ->assertJsonMissingPath('0.descripcion_enfermedad_alergia')->assertJsonMissingPath('0.padece_enfermedad');
        $this->assertStringNotContainsString('Penicilina', $this->getJson('/api/inscripciones')->assertOk()->getContent());

        // Lista de asistencia: solo el aviso, sin el detalle.
        $pdf = $this->actingAs($this->director)->get('/asistencia/pdf?id_curso='.$this->curso->id_curso)->assertOk()->getContent();
        $texto = $this->textoDelPdf($pdf);
        $this->assertStringContainsString('Alergia: ver ficha', $texto);
        $this->assertStringNotContainsString('Penicilina', $texto);
        $alumno->update(['tiene_alergia' => false, 'alergias' => null]);
        $this->assertStringNotContainsString('Alergia', $this->textoDelPdf($this->actingAs($this->director)->get('/asistencia/pdf?id_curso='.$this->curso->id_curso)->getContent()));
    }

    /** Texto legible de un PDF de dompdf (mismo método que el recorrido). */
    private function textoDelPdf(string $pdf): string
    {
        $texto = '';
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $flujos);
        foreach ($flujos[1] as $flujo) {
            $plano = @gzuncompress($flujo);
            preg_match_all('/\((?:\\\\.|[^\\\\)])*\)/s', $plano === false ? $flujo : $plano, $cadenas);
            foreach ($cadenas[0] as $cadena) {
                $valor = stripcslashes(substr($cadena, 1, -1));
                if (str_contains($valor, "\0") && strlen($valor) % 2 === 0) {
                    $valor = mb_convert_encoding($valor, 'UTF-8', 'UTF-16BE');
                }
                $texto .= $valor;
            }
            $texto .= ' ';
        }

        return $texto;
    }
}
