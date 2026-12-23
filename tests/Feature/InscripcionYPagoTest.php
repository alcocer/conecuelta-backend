<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\Usuario;
use App\Services\CobroInscripcionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Fase 5: inscripción sin "Dirección actual", fecha de inscripción desde el
 * inicio del curso, costo acordado según la situación de pago y pago único por
 * el costo acordado, en la web y en la API.
 */
class InscripcionYPagoTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private Usuario $director;

    private CasaCultura $casa;

    private Curso $curso;

    private Alumno $alumno;

    private Alumno $otroAlumno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->casa = $this->crearCasa('Casa A');
        $this->director = $this->crearDirector('directora', $this->casa)->usuario;
        $maestro = $this->crearMaestro('maestroa', $this->casa);
        $tutor = $this->crearTutor('Tutor', $this->casa);
        $this->alumno = $this->crearAlumno('Alumno', $this->casa, $tutor, 'GOMC800101HCSRRR09');
        $this->otroAlumno = $this->crearAlumno('Otro', $this->casa, $tutor, 'LOPM900215MCSPRR01');

        // Curso de $500 que inicia el 1 de enero de 2027.
        $this->curso = $this->crearCurso('Taller de pintura', $this->casa, $maestro, 500);
        $this->curso->update(['fecha_inicio' => '2027-01-01']);
    }

    private function datosInscripcion(array $cambios = []): array
    {
        return array_merge([
            'id_alumno' => $this->alumno->id_alumno,
            'id_curso' => $this->curso->id_curso,
            'situacion_pago' => 'PAGO_COMPLETO',
        ], $cambios);
    }

    private function datosPago(Inscripcion $inscripcion, mixed $monto): array
    {
        return [
            'id_inscripcion' => $inscripcion->id_inscripcion,
            'fecha_pago' => '2027-01-02',
            'monto' => $monto,
            'metodo_pago' => 'EFECTIVO',
        ];
    }

    // ------------------------------------------------- Nueva inscripción

    public function test_el_formulario_ya_no_pide_la_direccion_actual(): void
    {
        $this->actingAs($this->director)->get('/inscripciones-nueva')->assertOk()
            ->assertDontSee('name="direccion_actual"', false)
            ->assertDontSee('Dirección actual')
            ->assertSee('data-fecha-inicio="2027-01-01"', false)
            ->assertSee('data-costo="500.00"', false)
            ->assertSee('name="costo_acordado"', false);

        // Si se manda, no se guarda.
        $this->actingAs($this->director)->post('/inscripciones', $this->datosInscripcion(['direccion_actual' => 'Calle 1']))
            ->assertSessionHasNoErrors();
        $this->assertNull(Inscripcion::first()->direccion_actual);
    }

    public function test_la_fecha_de_inscripcion_toma_el_inicio_del_curso(): void
    {
        $this->actingAs($this->director)->post('/inscripciones', $this->datosInscripcion())->assertSessionHasNoErrors();
        $this->assertSame('2027-01-01', Inscripcion::first()->getRawOriginal('fecha_inscripcion'));

        // Un curso sin fecha de inicio usa la fecha de hoy.
        $sinFecha = $this->crearCurso('Sin fecha', $this->casa, $this->curso->maestro);
        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['id_curso' => $sinFecha->id_curso]))
            ->assertCreated();
        $this->assertSame(now()->toDateString(), Inscripcion::where('id_curso', $sinFecha->id_curso)->first()->getRawOriginal('fecha_inscripcion'));
    }

    public function test_una_fecha_anterior_al_inicio_del_curso_se_rechaza(): void
    {
        $mensaje = 'La fecha de inscripción no puede ser anterior al inicio del curso (01/01/2027).';

        $this->actingAs($this->director)->post('/inscripciones', $this->datosInscripcion(['fecha_inscripcion' => '2026-12-31']))
            ->assertSessionHasErrors(['fecha_inscripcion' => $mensaje]);

        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['fecha_inscripcion' => '2026-06-01']))
            ->assertStatus(422)->assertJsonPath('errors.fecha_inscripcion.0', $mensaje);

        // El mismo día de inicio o después sí se permite.
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['fecha_inscripcion' => '2027-01-01']))->assertCreated();
        $this->assertSame(1, Inscripcion::count());
    }

    public function test_pago_completo_con_un_costo_menor_se_rechaza(): void
    {
        $this->actingAs($this->director)->post('/inscripciones', $this->datosInscripcion(['costo_acordado' => 400]))
            ->assertSessionHasErrors(['costo_acordado' => 'Con pago completo, el costo acordado debe ser el costo del curso ($500.00).']);

        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['costo_acordado' => 400]))
            ->assertStatus(422)->assertJsonValidationErrors('costo_acordado');

        // Sin mandar costo, o mandando el del curso, queda el costo del curso.
        $this->postJson('/api/inscripciones', $this->datosInscripcion())->assertCreated()->assertJsonPath('costo_acordado', '500.00');
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['id_alumno' => $this->otroAlumno->id_alumno, 'costo_acordado' => '500']))
            ->assertCreated();
    }

    public function test_un_descuento_por_encima_del_costo_se_rechaza(): void
    {
        $mensaje = 'El costo acordado no puede ser mayor que el costo del curso ($500.00).';

        $this->actingAs($this->director)->post('/inscripciones', $this->datosInscripcion(['situacion_pago' => 'DESCUENTO', 'costo_acordado' => 500.01]))
            ->assertSessionHasErrors(['costo_acordado' => $mensaje]);

        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['situacion_pago' => 'BECADO', 'costo_acordado' => 800]))
            ->assertStatus(422)->assertJsonPath('errors.costo_acordado.0', $mensaje);
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['situacion_pago' => 'DESCUENTO', 'costo_acordado' => -1]))
            ->assertStatus(422)->assertJsonValidationErrors('costo_acordado');

        // Bajarlo sí se permite.
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['situacion_pago' => 'DESCUENTO', 'costo_acordado' => 350]))
            ->assertCreated()->assertJsonPath('costo_acordado', '350.00');
    }

    // ---------------------------------------------------------------- Pagos

    public function test_un_pago_menor_o_mayor_al_costo_acordado_se_rechaza(): void
    {
        $inscripcion = $this->crearInscripcion($this->alumno, $this->curso, 'FOLIO-1', 'DESCUENTO', 300);
        $mensaje = 'El pago debe ser exactamente el costo acordado de la inscripción ($300.00), en una sola exhibición.';

        $this->actingAs($this->director)->post('/pagos', $this->datosPago($inscripcion, 299.99))
            ->assertSessionHasErrors(['monto' => $mensaje]);
        $this->actingAs($this->director)->post('/pagos', $this->datosPago($inscripcion, 500))
            ->assertSessionHasErrors(['monto' => $mensaje]);

        Sanctum::actingAs($this->director);
        $this->postJson('/api/pagos', $this->datosPago($inscripcion, 150))
            ->assertStatus(422)->assertJsonPath('errors.monto.0', $mensaje);
        $this->assertSame(0, Pago::count());

        // Exactamente el costo acordado sí.
        $this->postJson('/api/pagos', $this->datosPago($inscripcion, '300.00'))->assertCreated();
        $this->assertEquals(300, $inscripcion->fresh()->monto_pagado);
    }

    public function test_un_segundo_pago_de_la_misma_inscripcion_se_rechaza(): void
    {
        $inscripcion = $this->crearInscripcion($this->alumno, $this->curso, 'FOLIO-1');

        $this->actingAs($this->director)->post('/pagos', $this->datosPago($inscripcion, 500))->assertSessionHasNoErrors();

        $this->actingAs($this->director)->post('/pagos', $this->datosPago($inscripcion, 500))
            ->assertSessionHasErrors(['id_inscripcion' => CobroInscripcionService::MENSAJE_PAGADA]);

        Sanctum::actingAs($this->director);
        $this->postJson('/api/pagos', $this->datosPago($inscripcion, 500))
            ->assertStatus(422)->assertJsonPath('errors.id_inscripcion.0', CobroInscripcionService::MENSAJE_PAGADA);

        $this->assertSame(1, Pago::count());
        $this->assertEquals(500, $inscripcion->fresh()->monto_pagado);
    }

    public function test_una_beca_completa_queda_pagada_sin_registrar_pago(): void
    {
        $this->actingAs($this->director)->post('/inscripciones', $this->datosInscripcion(['situacion_pago' => 'BECADO', 'costo_acordado' => 0]))
            ->assertSessionHasNoErrors();
        $inscripcion = Inscripcion::first();

        $this->assertTrue($inscripcion->estaPagada());
        $this->actingAs($this->director)->get("/inscripciones/{$inscripcion->id_inscripcion}")->assertOk()
            ->assertSee('Pagada')->assertDontSee('+ Registrar pago');

        Sanctum::actingAs($this->director);
        $this->postJson('/api/pagos', $this->datosPago($inscripcion, 0.01))
            ->assertStatus(422)->assertJsonPath('errors.id_inscripcion.0', CobroInscripcionService::MENSAJE_PAGADA);
        $this->assertSame(0, Pago::count());
    }

    public function test_el_formulario_de_pago_solo_ofrece_inscripciones_sin_pagar_con_el_monto_fijo(): void
    {
        $pagada = $this->crearInscripcion($this->alumno, $this->curso, 'FOLIO-PAGADA');
        $this->crearPago($pagada, 500, 'REC-1');
        $becada = $this->crearInscripcion($this->otroAlumno, $this->curso, 'FOLIO-BECADA', 'BECADO', 0);
        $otroCurso = $this->crearCurso('Taller de danza', $this->casa, $this->curso->maestro, 250);
        $pendiente = $this->crearInscripcion($this->alumno, $otroCurso, 'FOLIO-PENDIENTE');

        $this->actingAs($this->director)->get('/pagos-nuevo')->assertOk()
            ->assertSee('FOLIO-PENDIENTE')
            ->assertSee('data-costo="250.00"', false)
            ->assertDontSee('FOLIO-PAGADA')
            ->assertDontSee('FOLIO-BECADA')
            ->assertSee('readonly', false)
            ->assertDontSee('abono')->assertDontSee('saldo');

        $this->assertFalse($pendiente->estaPagada());
        $this->assertTrue($becada->estaPagada());
    }

    // ------------------------------------------------- Editar la inscripción

    public function test_al_editar_se_respetan_las_mismas_reglas_de_costo(): void
    {
        $inscripcion = $this->crearInscripcion($this->alumno, $this->curso, 'FOLIO-1');
        Sanctum::actingAs($this->director);

        $this->putJson("/api/inscripciones/{$inscripcion->id_inscripcion}", ['situacion_pago' => 'DESCUENTO', 'costo_acordado' => 600])
            ->assertStatus(422)->assertJsonValidationErrors('costo_acordado');
        $this->putJson("/api/inscripciones/{$inscripcion->id_inscripcion}", ['situacion_pago' => 'DESCUENTO', 'costo_acordado' => 200])
            ->assertOk()->assertJsonPath('costo_acordado', '200.00');

        // Volver a pago completo toma el costo del curso.
        $this->actingAs($this->director)->put("/inscripciones/{$inscripcion->id_inscripcion}", [
            'estado' => 'ACTIVA', 'situacion_pago' => 'PAGO_COMPLETO', 'costo_acordado' => '200.00',
        ])->assertSessionHasNoErrors();
        $this->assertEquals(500, $inscripcion->fresh()->costo_acordado);

        // Con el pago ya registrado el costo no cambia, pero el estado sí.
        $this->crearPago($inscripcion, 500, 'REC-1');
        $this->putJson("/api/inscripciones/{$inscripcion->id_inscripcion}", ['situacion_pago' => 'BECADO', 'costo_acordado' => 0])
            ->assertStatus(422)->assertJsonPath('errors.costo_acordado.0', CobroInscripcionService::MENSAJE_COSTO_CON_PAGO);

        $this->curso->update(['costo_inscripcion' => 650]);
        $this->actingAs($this->director)->put("/inscripciones/{$inscripcion->id_inscripcion}", [
            'estado' => 'COMPLETADA', 'situacion_pago' => 'PAGO_COMPLETO', 'costo_acordado' => '500.00',
        ])->assertSessionHasNoErrors();
        $this->assertSame('COMPLETADA', $inscripcion->fresh()->estado);
        $this->assertEquals(500, $inscripcion->fresh()->costo_acordado);
    }
}
