<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Maestro;
use App\Models\Pago;
use App\Models\Tutor;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Validaciones de fechas y horarios, en web y API, en alta y en edición:
 * hora de fin después de la de inicio, datos de calendario obligatorios en
 * cursos activos, fecha de pago no futura (hora de México), fin de cargo del
 * director no anterior al inicio y fecha de nacimiento del alumno. Los
 * registros viejos que no cumplen se pueden consultar y la regla se les
 * aplica al editarlos.
 */
class ValidacionesFechasYHorariosTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const HORA_FIN = 'La hora de fin debe ser posterior a la hora de inicio.';

    private const PAGO_FUTURO = 'La fecha de pago no puede ser futura.';

    private const FIN_DE_CARGO = 'La fecha de fin de cargo no puede ser anterior a la de inicio.';

    private const NACIMIENTO = 'Escribe una fecha de nacimiento válida.';

    private CasaCultura $casa;

    private Usuario $director;

    private Maestro $maestro;

    private Tutor $tutor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
        $this->maestro = $this->crearMaestro('maestroa', $this->casa);
        $this->tutor = $this->crearTutor('Tutor', $this->casa);
    }

    private function datosCurso(array $cambios = []): array
    {
        return array_merge([
            'nombre_curso' => 'Danza', 'id_casa_cultura' => $this->casa->id_casa_cultura, 'id_maestro' => $this->maestro->id_maestro,
            'periodo' => 'ENERO-JULIO', 'costo_inscripcion' => 300, 'estado' => 'ACTIVO',
            'fecha_inicio' => '2027-02-01', 'fecha_fin' => '2027-05-31',
            'dias' => ['MIERCOLES', 'VIERNES'], 'hora_inicio' => '17:00', 'hora_fin' => '19:00',
        ], $cambios);
    }

    /** Curso guardado con su calendario completo. */
    private function cursoCompleto(string $nombre = 'Pintura'): Curso
    {
        $curso = $this->crearCurso($nombre, $this->casa, $this->maestro);
        $curso->update(['fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30', 'hora_inicio' => '16:00', 'hora_fin' => '18:00']);
        $curso->guardarDias(['LUNES']);

        return $curso->fresh();
    }

    private function datosAlumno(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Sofia', 'apellido_paterno' => 'Ramirez', 'curp' => 'RACS120310MCSMRF01',
            'id_tutor' => $this->tutor->id_tutor, 'parentesco_tutor' => 'MADRE',
            'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => '0', 'tiene_alergia' => '0',
        ], $cambios);
    }

    // --------------------------------------------- 1. Hora de fin del curso

    public function test_hora_de_fin_igual_o_anterior_a_la_de_inicio_se_rechaza_en_web_y_api(): void
    {
        foreach (['17:00', '16:30'] as $fin) {
            $this->actingAs($this->director)->post('/cursos', $this->datosCurso(['hora_fin' => $fin]))
                ->assertSessionHasErrors(['hora_fin' => self::HORA_FIN]);
        }
        // Formato de 24 horas (HH:MM).
        $this->actingAs($this->director)->post('/cursos', $this->datosCurso(['hora_inicio' => '5 pm']))
            ->assertSessionHasErrors(['hora_inicio' => 'Escribe la hora de inicio en formato de 24 horas (HH:MM).']);

        Sanctum::actingAs($this->director);
        $this->postJson('/api/cursos', $this->datosCurso(['hora_fin' => '17:00']))
            ->assertStatus(422)->assertJsonPath('errors.hora_fin.0', self::HORA_FIN);
        $this->assertSame(0, Curso::count());

        // Al editar, también en la API cuando solo se manda una de las dos horas.
        $pintura = $this->cursoCompleto();
        $this->putJson("/api/cursos/{$pintura->id_curso}", ['hora_fin' => '15:00'])
            ->assertStatus(422)->assertJsonPath('errors.hora_fin.0', self::HORA_FIN);
        $this->putJson("/api/cursos/{$pintura->id_curso}", ['hora_inicio' => '18:00'])
            ->assertStatus(422)->assertJsonPath('errors.hora_fin.0', self::HORA_FIN);
        $this->putJson("/api/cursos/{$pintura->id_curso}", ['hora_fin' => '18:30'])->assertOk();
        $this->actingAs($this->director)->put("/cursos/{$pintura->id_curso}", $this->datosCurso(['nombre_curso' => 'Pintura', 'hora_inicio' => '19:00']))
            ->assertSessionHasErrors(['hora_fin' => self::HORA_FIN]);

        // La hora válida se acepta.
        $this->actingAs($this->director)->post('/cursos', $this->datosCurso())->assertSessionHasNoErrors();
        $this->assertSame(1, Curso::where('nombre_curso', 'Danza')->count());
    }

    // ------------------------------- 2. Calendario obligatorio en cursos activos

    public function test_curso_activo_sin_fechas_dias_u_horario_se_rechaza_y_finalizado_se_acepta(): void
    {
        $sinCalendario = Arr::except($this->datosCurso(), ['fecha_inicio', 'fecha_fin', 'dias', 'hora_inicio', 'hora_fin']);

        $this->actingAs($this->director)->post('/cursos', $sinCalendario)->assertSessionHasErrors([
            'fecha_inicio' => 'Un curso activo necesita su fecha de inicio.',
            'fecha_fin' => 'Un curso activo necesita su fecha de fin.',
            'dias' => 'Elige al menos un día de clase.',
            'hora_inicio' => 'Un curso activo necesita su hora de inicio.',
            'hora_fin' => 'Un curso activo necesita su hora de fin.',
        ]);
        // Sin estado, el curso nuevo queda ACTIVO y también los necesita.
        Sanctum::actingAs($this->director);
        $this->postJson('/api/cursos', Arr::except($sinCalendario, 'estado'))->assertStatus(422)
            ->assertJsonValidationErrors(['fecha_inicio', 'fecha_fin', 'dias', 'hora_inicio', 'hora_fin'])
            ->assertJsonPath('errors.dias.0', 'Elige al menos un día de clase.');
        $this->postJson('/api/cursos', $this->datosCurso(['dias' => []]))->assertStatus(422)->assertJsonValidationErrors('dias');
        $this->assertSame(0, Curso::count());

        // Finalizado o cancelado puede quedar sin esos datos.
        $this->actingAs($this->director)->post('/cursos', array_merge($sinCalendario, ['estado' => 'FINALIZADO']))->assertSessionHasNoErrors();
        $this->postJson('/api/cursos', ['estado' => 'CANCELADO', 'nombre_curso' => 'Teatro'] + $sinCalendario)->assertCreated();
        $this->assertSame(2, Curso::count());

        // Volver a ACTIVO un curso finalizado sin calendario pide los datos (web y API).
        $finalizado = Curso::where('estado', 'FINALIZADO')->sole();
        $this->putJson("/api/cursos/{$finalizado->id_curso}", ['estado' => 'ACTIVO'])->assertStatus(422)
            ->assertJsonValidationErrors(['fecha_inicio', 'fecha_fin', 'dias', 'hora_inicio', 'hora_fin']);
        $this->actingAs($this->director)->put("/cursos/{$finalizado->id_curso}", $sinCalendario)
            ->assertSessionHasErrors(['fecha_inicio', 'fecha_fin', 'dias', 'hora_inicio', 'hora_fin']);
        $this->assertSame('FINALIZADO', $finalizado->fresh()->estado);
    }

    public function test_un_curso_activo_viejo_sin_calendario_se_consulta_y_se_le_pide_al_editar(): void
    {
        // Curso viejo: ACTIVO, sin fechas, días ni horario.
        $viejo = $this->crearCurso('Grabado', $this->casa, $this->maestro);

        $this->actingAs($this->director)->get('/cursos')->assertOk()->assertSee('Grabado');
        $this->actingAs($this->director)->get("/cursos/{$viejo->id_curso}")->assertOk()->assertSee('Grabado');
        $this->actingAs($this->director)->get("/cursos/{$viejo->id_curso}/editar")->assertOk();
        Sanctum::actingAs($this->director);
        $this->getJson("/api/cursos/{$viejo->id_curso}")->assertOk();

        // Al editarlo se le pide lo que falta, aunque solo se cambie otro dato.
        $this->putJson("/api/cursos/{$viejo->id_curso}", ['cupo_maximo' => 15])->assertStatus(422)
            ->assertJsonValidationErrors(['fecha_inicio', 'fecha_fin', 'dias', 'hora_inicio', 'hora_fin']);
        $this->putJson("/api/cursos/{$viejo->id_curso}", ['cupo_maximo' => 15, 'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30',
            'dias' => ['JUEVES'], 'hora_inicio' => '09:00', 'hora_fin' => '11:00'])->assertOk()->assertJsonPath('dias', ['JUEVES']);
    }

    public function test_la_revision_de_choques_del_maestro_ya_no_se_salta_con_datos_vacios(): void
    {
        $this->cursoCompleto();

        // Mismo maestro, lunes 16:00-18:00: sin días o sin horas antes no se revisaba.
        Sanctum::actingAs($this->director);
        $this->postJson('/api/cursos', $this->datosCurso(['dias' => [], 'hora_inicio' => null, 'hora_fin' => null]))
            ->assertStatus(422)->assertJsonValidationErrors(['dias', 'hora_inicio', 'hora_fin']);
        $this->postJson('/api/cursos', $this->datosCurso(['dias' => ['LUNES'], 'hora_inicio' => '17:00', 'hora_fin' => '19:00']))
            ->assertStatus(422)->assertJsonPath('errors.id_maestro.0', 'El maestro ya tiene el curso Pintura los lunes de 16:00 a 18:00.');
    }

    // ------------------------------------------------- 3. Fecha de pago

    public function test_la_zona_horaria_es_la_de_mexico(): void
    {
        $this->assertSame('America/Mexico_City', config('app.timezone'));
    }

    public function test_pago_con_fecha_futura_se_rechaza_en_pagos_y_en_nueva_inscripcion(): void
    {
        $curso = $this->cursoCompleto();
        $alumno = $this->crearAlumno('Alumno', $this->casa, $this->tutor, 'AAAA000001HCSXXX01');
        $inscripcion = $this->crearInscripcion($alumno, $curso, 'FOLIO-1');
        $manana = today()->addDay()->toDateString();
        $pago = ['id_inscripcion' => $inscripcion->id_inscripcion, 'fecha_pago' => $manana, 'monto' => 500, 'metodo_pago' => 'EFECTIVO'];

        // Módulo de Pagos.
        $this->actingAs($this->director)->post('/pagos', $pago)->assertSessionHasErrors(['fecha_pago' => self::PAGO_FUTURO]);
        Sanctum::actingAs($this->director);
        $this->postJson('/api/pagos', $pago)->assertStatus(422)->assertJsonPath('errors.fecha_pago.0', self::PAGO_FUTURO);

        // "Registrar pago" de Nueva inscripción (web y API).
        $otro = $this->crearAlumno('Otro', $this->casa, $this->tutor, 'AAAA000002HCSXXX02');
        $this->actingAs($this->director)->post('/inscripciones', [
            'id_alumno' => $otro->id_alumno, 'id_curso' => $curso->id_curso, 'situacion_pago' => 'PAGO_COMPLETO',
            'registrar_pago' => '1', 'pago' => ['fecha_pago' => $manana, 'monto' => '500', 'metodo_pago' => 'EFECTIVO'],
        ])->assertSessionHasErrors(['pago.fecha_pago' => self::PAGO_FUTURO]);
        $this->postJson('/api/inscripciones', [
            'id_alumno' => $otro->id_alumno, 'id_curso' => $curso->id_curso,
            'pago' => ['fecha_pago' => $manana, 'metodo_pago' => 'EFECTIVO'],
        ])->assertStatus(422)->assertJsonValidationErrors(['pago.fecha_pago' => self::PAGO_FUTURO]);
        $this->assertSame(1, Inscripcion::count());
        $this->assertSame(0, Pago::count());

        // Hoy sí se acepta, y al editar en la API tampoco puede ser futura.
        $this->postJson('/api/pagos', ['fecha_pago' => today()->toDateString()] + $pago)->assertCreated();
        $registrado = Pago::sole();
        $this->putJson("/api/pagos/{$registrado->id_pago}", ['fecha_pago' => $manana])
            ->assertStatus(422)->assertJsonPath('errors.fecha_pago.0', self::PAGO_FUTURO);
    }

    public function test_hoy_se_cuenta_con_la_hora_de_mexico(): void
    {
        // 30 de diciembre a las 23:30 en México ya es 31 de diciembre en UTC.
        Carbon::setTestNow(Carbon::parse('2026-12-30 23:30', 'America/Mexico_City'));
        $inscripcion = $this->crearInscripcion($this->crearAlumno('Alumno', $this->casa, $this->tutor, 'AAAA000001HCSXXX01'), $this->cursoCompleto(), 'FOLIO-1');
        $pago = ['id_inscripcion' => $inscripcion->id_inscripcion, 'monto' => 500, 'metodo_pago' => 'EFECTIVO'];

        Sanctum::actingAs($this->director);
        $this->postJson('/api/pagos', $pago + ['fecha_pago' => '2026-12-31'])
            ->assertStatus(422)->assertJsonPath('errors.fecha_pago.0', self::PAGO_FUTURO);
        $this->postJson('/api/pagos', $pago + ['fecha_pago' => '2026-12-30'])->assertCreated();

        Carbon::setTestNow();
    }

    // -------------------------------------------- 4. Fin de cargo del director

    public function test_fin_de_cargo_anterior_al_inicio_se_rechaza_en_web_y_api(): void
    {
        // El director empezó su cargo el 2026-01-01.
        $director = $this->director->director;
        $admin = $this->crearAdministrador('general', general: true);
        $datos = ['usuario_login' => 'directora', 'telefono' => '9610000000'];

        $this->actingAs($admin)->put("/directores/{$director->id_director}", $datos + ['fecha_fin_cargo' => '2025-12-31'])
            ->assertSessionHasErrors(['fecha_fin_cargo' => self::FIN_DE_CARGO]);

        // En la API solo se manda el fin: se compara con el inicio guardado.
        Sanctum::actingAs($admin);
        $this->putJson("/api/directores/{$director->id_director}", ['fecha_fin_cargo' => '2025-06-30'])
            ->assertStatus(422)->assertJsonPath('errors.fecha_fin_cargo.0', self::FIN_DE_CARGO);
        $this->assertNull($director->fresh()->fecha_fin_cargo);

        // El mismo día del inicio o después se acepta.
        $this->putJson("/api/directores/{$director->id_director}", ['fecha_fin_cargo' => '2026-01-01'])->assertOk();
        $this->actingAs($admin)->put("/directores/{$director->id_director}", $datos + ['fecha_fin_cargo' => '2027-12-31'])->assertSessionHasNoErrors();
        $this->assertSame('2027-12-31', Carbon::parse($director->fresh()->fecha_fin_cargo)->toDateString());
        // El inicio guardado no cambia.
        $this->assertSame('2026-01-01', Carbon::parse($director->fresh()->fecha_inicio_cargo)->toDateString());
    }

    // ------------------------------------- 6. Fecha de nacimiento del alumno

    public function test_alumno_sin_fecha_de_nacimiento_futura_o_de_hace_mas_de_100_anos_se_rechaza(): void
    {
        $casos = [
            'sin fecha' => null,
            'futura' => today()->addDay()->toDateString(),
            'más de 100 años' => today()->subYears(100)->subDay()->toDateString(),
            'no es fecha' => '2012-02-31',
        ];

        Sanctum::actingAs($this->director);
        foreach ($casos as $caso => $fecha) {
            $datos = $fecha === null ? Arr::except($this->datosAlumno(), 'fecha_nacimiento') : $this->datosAlumno(['fecha_nacimiento' => $fecha]);
            $this->actingAs($this->director)->post('/alumnos', $datos)->assertSessionHasErrors(['fecha_nacimiento' => self::NACIMIENTO]);
            $this->postJson('/api/alumnos', $datos)->assertStatus(422)->assertJsonPath('errors.fecha_nacimiento.0', self::NACIMIENTO);
        }
        $this->assertSame(0, Alumno::count());

        // Hace exactamente 100 años todavía se acepta.
        $this->postJson('/api/alumnos', $this->datosAlumno(['fecha_nacimiento' => today()->subYears(100)->toDateString()]))->assertCreated();
        $alumno = Alumno::sole();

        // Al editar también es obligatoria y válida.
        $this->actingAs($this->director)->put("/alumnos/{$alumno->id_alumno}", Arr::except($this->datosAlumno(), 'fecha_nacimiento'))
            ->assertSessionHasErrors(['fecha_nacimiento' => self::NACIMIENTO]);
        $this->putJson("/api/alumnos/{$alumno->id_alumno}", ['curp' => 'RACS120310MCSMRF01', 'fecha_nacimiento' => today()->addDay()->toDateString()])
            ->assertStatus(422)->assertJsonPath('errors.fecha_nacimiento.0', self::NACIMIENTO);
        $this->actingAs($this->director)->put("/alumnos/{$alumno->id_alumno}", $this->datosAlumno(['fecha_nacimiento' => '2013-08-20']))->assertSessionHasNoErrors();
        $this->assertSame('2013-08-20', $alumno->usuario->fresh()->fecha_nacimiento->toDateString());
    }

    public function test_un_alumno_viejo_sin_fecha_se_consulta_y_se_le_pide_al_editar(): void
    {
        $viejo = $this->crearAlumno('Viejo', $this->casa, $this->tutor, 'RACS120310MCSMRF01');
        $this->assertNull($viejo->usuario->fecha_nacimiento);

        $this->actingAs($this->director)->get('/alumnos')->assertOk()->assertSee('Viejo');
        $this->actingAs($this->director)->get("/alumnos/{$viejo->id_alumno}")->assertOk();
        $formulario = $this->actingAs($this->director)->get("/alumnos/{$viejo->id_alumno}/editar")->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="fecha_nacimiento" value=""[^>]*required/', $formulario);

        // En la API, aunque la edición sea parcial, se le pide mientras no la tenga.
        Sanctum::actingAs($this->director);
        $this->getJson("/api/alumnos/{$viejo->id_alumno}")->assertOk();
        $this->putJson("/api/alumnos/{$viejo->id_alumno}", ['curp' => 'RACS120310MCSMRF01', 'escolaridad' => 'Primaria'])
            ->assertStatus(422)->assertJsonPath('errors.fecha_nacimiento.0', self::NACIMIENTO);
        $this->putJson("/api/alumnos/{$viejo->id_alumno}", ['curp' => 'RACS120310MCSMRF01', 'escolaridad' => 'Primaria', 'fecha_nacimiento' => '2012-03-10'])->assertOk();
        // Ya con fecha, un cambio parcial no la pide otra vez.
        $this->putJson("/api/alumnos/{$viejo->id_alumno}", ['curp' => 'RACS120310MCSMRF01', 'escolaridad' => 'Secundaria'])->assertOk();
    }

    public function test_la_edad_al_inscribirse_se_calcula_con_la_fecha_de_inscripcion(): void
    {
        // Nació el 5 de enero de 2016: hoy (30/12/2026) tiene 10 años, y el
        // 11 de enero de 2027, cuando empieza el curso, ya tiene 11.
        Carbon::setTestNow(Carbon::parse('2026-12-30 10:00', 'America/Mexico_City'));
        $curso = $this->cursoCompleto();
        $alumno = $this->crearAlumno('Alumno', $this->casa, $this->tutor, 'AAAA000001HCSXXX01');
        $alumno->usuario->update(['fecha_nacimiento' => '2016-01-05']);
        $otro = $this->crearAlumno('Otro', $this->casa, $this->tutor, 'AAAA000002HCSXXX02');
        $otro->usuario->update(['fecha_nacimiento' => '2016-01-05']);

        $this->actingAs($this->director)->post('/inscripciones', ['id_alumno' => $alumno->id_alumno, 'id_curso' => $curso->id_curso, 'situacion_pago' => 'PAGO_COMPLETO'])
            ->assertSessionHasNoErrors();
        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', ['id_alumno' => $otro->id_alumno, 'id_curso' => $curso->id_curso, 'fecha_inscripcion' => '2027-03-01'])
            ->assertCreated()->assertJsonPath('edad_al_inscribirse', 11);

        $this->assertSame(11, Inscripcion::where('id_alumno', $alumno->id_alumno)->value('edad_al_inscribirse'));
        $this->assertSame(10, Inscripcion::edadAl('2016-01-05', '2027-01-04'));
        $this->assertNull(Inscripcion::edadAl(null, '2027-01-04'));

        Carbon::setTestNow();
    }
}
