<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Modificacion;
use App\Models\Pago;
use App\Models\Usuario;
use App\Services\CobroInscripcionService;
use App\Services\PermisoAreaService;
use App\Services\RegistroPagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * "Nueva inscripción" con el apartado "Registrar pago": inscribir y cobrar en
 * un solo paso, con las reglas del módulo de Pagos y todo o nada, en la web y
 * en la API. El módulo de Pagos sigue funcionando igual.
 */
class InscripcionConPagoTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private Usuario $director;

    private CasaCultura $casa;

    private Curso $curso;

    private Alumno $alumno;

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

        // Curso de $500 sin fecha de inicio (la inscripción toma la de hoy).
        $this->curso = $this->crearCurso('Taller de pintura', $this->casa, $maestro, 500);
    }

    private function datosInscripcion(array $cambios = []): array
    {
        return array_merge([
            'id_alumno' => $this->alumno->id_alumno,
            'id_curso' => $this->curso->id_curso,
            'situacion_pago' => 'PAGO_COMPLETO',
        ], $cambios);
    }

    /** Inscripción web con el apartado "Registrar pago" abierto. */
    private function datosConPago(array $pago = [], array $cambios = []): array
    {
        return $this->datosInscripcion($cambios) + [
            'registrar_pago' => '1',
            'pago' => array_merge(['fecha_pago' => now()->toDateString(), 'monto' => '500.00', 'metodo_pago' => 'TRANSFERENCIA'], $pago),
        ];
    }

    private function nadaGuardado(): void
    {
        $this->assertSame(0, Inscripcion::count(), 'no debe quedar la inscripción');
        $this->assertSame(0, Pago::count(), 'no debe quedar el pago');
        $this->assertSame(0, Modificacion::count(), 'no debe quedar nada en la bitácora');
    }

    // ------------------------------------------------- Formulario

    public function test_el_formulario_ofrece_registrar_pago_cerrado_con_fecha_de_hoy_y_monto_fijo(): void
    {
        $this->actingAs($this->director)->get('/inscripciones-nueva')->assertOk()
            ->assertSee('id="boton_pago"', false)->assertSee('>Registrar pago</button>', false)
            ->assertSee('name="registrar_pago" value="0"', false)
            ->assertSee('<div id="apartado_pago"  hidden >', false)
            ->assertSee('name="pago[fecha_pago]" value="'.now()->toDateString().'"', false)
            ->assertSee('name="pago[monto]" value="" readonly required', false)
            ->assertSee('name="pago[metodo_pago]"', false)
            // Sin selector de inscripción: es la que se está creando.
            ->assertDontSee('name="id_inscripcion"', false);
    }

    // ------------------------------------------------- Inscribir y pagar en un paso

    public function test_inscribe_y_paga_en_un_solo_paso_desde_la_web(): void
    {
        $r = $this->actingAs($this->director)->post('/inscripciones', $this->datosConPago());

        $inscripcion = Inscripcion::sole();
        $r->assertRedirect(route('inscripciones.show', $inscripcion))->assertSessionHasNoErrors()
            ->assertSessionHas('exito', 'Inscripción y pago registrados. Folio: '.$inscripcion->numero_folio)
            ->assertSessionHas('ofrecer_comprobante', true);

        $pago = Pago::sole();
        $this->assertSame($inscripcion->id_inscripcion, $pago->id_inscripcion);
        $this->assertEquals(500, $pago->monto);
        $this->assertSame('TRANSFERENCIA', $pago->metodo_pago);
        $this->assertStringStartsWith('REC-', $pago->numero_recibo);
        $this->assertSame($this->director->id_usuario, $pago->id_usuario_recibio);
        $this->assertEquals(500, $inscripcion->monto_pagado);
        $this->assertTrue($inscripcion->estaPagada());

        // Las dos acciones quedan en la bitácora, en orden.
        $this->assertSame(['Inscripcion', 'Pago'], Modificacion::orderBy('id_modificacion')->pluck('entidad')->all());
        $this->assertSame("Registró un pago de \$500.00 para la inscripción folio {$inscripcion->numero_folio}.", Modificacion::where('entidad', 'Pago')->value('descripcion'));

        // Se ofrece el comprobante y este muestra el pago.
        $this->actingAs($this->director)->get(route('inscripciones.show', $inscripcion))
            ->assertSee('Ya puede entregar el comprobante')->assertSee(route('inscripciones.comprobante', $inscripcion));
        $html = view('inscripciones.comprobante', ['inscripcion' => $inscripcion->fresh(['alumno.usuario', 'curso.casaCultura', 'curso.maestro.usuario', 'pagos'])])->render();
        $this->assertStringContainsString($pago->numero_recibo, $html);
        $this->assertStringContainsString('TRANSFERENCIA', $html);
        $comprobante = $this->actingAs($this->director)->get(route('inscripciones.comprobante', $inscripcion))->assertOk();
        $this->assertStringContainsString($pago->numero_recibo, $this->textoDelPdf($comprobante->getContent()));

        // El pago aparece normal en el módulo de Pagos.
        $this->actingAs($this->director)->get('/pagos')->assertOk()->assertSee('Taller de pintura')
            ->assertSee('TRANSFERENCIA')->assertDontSee('No hay pagos para mostrar.');
    }

    public function test_sin_abrir_el_apartado_la_inscripcion_se_guarda_sin_pago_como_antes(): void
    {
        // El apartado cerrado no envía sus campos (están desactivados).
        $this->actingAs($this->director)->post('/inscripciones', $this->datosInscripcion(['registrar_pago' => '0']))
            ->assertSessionHasNoErrors()->assertSessionHas('exito', fn ($m) => str_starts_with($m, 'Inscripción registrada. Folio: '));

        $this->assertSame(1, Inscripcion::count());
        $this->assertSame(0, Pago::count());
        $this->assertFalse(Inscripcion::sole()->estaPagada());
    }

    public function test_inscribe_y_paga_en_un_solo_paso_por_la_api(): void
    {
        Sanctum::actingAs($this->director);

        $r = $this->postJson('/api/inscripciones', $this->datosInscripcion([
            'situacion_pago' => 'DESCUENTO', 'costo_acordado' => 350,
            'pago' => ['fecha_pago' => '2026-12-02', 'metodo_pago' => 'EFECTIVO', 'numero_recibo' => 'REC-PROPIO-1'],
        ]))->assertCreated();

        // El monto es el costo acordado, no hace falta enviarlo.
        $this->assertEquals(350, $r->json('monto_pagado'));
        $r->assertJsonCount(1, 'pagos')
            ->assertJsonPath('pagos.0.numero_recibo', 'REC-PROPIO-1')->assertJsonPath('pagos.0.metodo_pago', 'EFECTIVO');
        $this->assertEquals(350, Pago::sole()->monto);
        $this->assertSame(Inscripcion::sole()->id_inscripcion, Pago::sole()->id_inscripcion);

        // Sin "pago" responde como siempre.
        $otro = $this->crearAlumno('Otro', $this->casa, $this->crearTutor('Tutor2', $this->casa), 'LOPM900215MCSPRR01');
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['id_alumno' => $otro->id_alumno]))
            ->assertCreated()->assertJsonMissingPath('pagos');
        $this->assertSame(1, Pago::count());
    }

    // ------------------------------------------------- Pago inválido: no se guarda nada

    public function test_si_el_pago_es_invalido_no_se_guarda_ni_la_inscripcion_ni_el_pago(): void
    {
        $casos = [
            'sin método' => [['metodo_pago' => ''], 'pago.metodo_pago'],
            'método desconocido' => [['metodo_pago' => 'TARJETA'], 'pago.metodo_pago'],
            'sin fecha' => [['fecha_pago' => ''], 'pago.fecha_pago'],
            'fecha inválida' => [['fecha_pago' => '2027-02-31'], 'pago.fecha_pago'],
            // Monto distinto del costo acordado: se revisa dentro de la
            // transacción, después de crear la inscripción, que se deshace.
            'monto menor' => [['monto' => '400'], 'pago.monto'],
            'monto mayor' => [['monto' => '600'], 'pago.monto'],
        ];

        foreach ($casos as $caso => [$pago, $campo]) {
            $this->actingAs($this->director)->from('/inscripciones-nueva')
                ->post('/inscripciones', $this->datosConPago($pago))
                ->assertRedirect('/inscripciones-nueva')->assertSessionHasErrors($campo);
            $this->nadaGuardado();
            $this->assertSame('1', session()->getOldInput('registrar_pago'), "{$caso}: conserva el apartado abierto");
        }

        // El formulario regresa con lo capturado y el apartado abierto.
        $this->actingAs($this->director)->from('/inscripciones-nueva')
            ->post('/inscripciones', $this->datosConPago(['monto' => '400', 'metodo_pago' => 'DEPOSITO', 'fecha_pago' => '2026-12-04']))
            ->assertSessionHasErrors(['pago.monto' => 'El pago debe ser exactamente el costo acordado de la inscripción ($500.00), en una sola exhibición.']);
        $this->actingAs($this->director)->get('/inscripciones-nueva')
            ->assertSee('name="registrar_pago" value="1"', false)
            ->assertSee('<div id="apartado_pago" >', false)
            ->assertSee('name="pago[fecha_pago]" value="2026-12-04"', false)
            ->assertSee('<option value="DEPOSITO" selected', false);

        // API.
        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['pago' => ['metodo_pago' => 'EFECTIVO']]))
            ->assertStatus(422)->assertJsonValidationErrors('pago.fecha_pago');
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['pago' => ['fecha_pago' => '2026-12-02']]))
            ->assertStatus(422)->assertJsonValidationErrors('pago.metodo_pago');
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['pago' => ['fecha_pago' => '2026-12-02', 'metodo_pago' => 'EFECTIVO', 'monto' => 500]]))
            ->assertStatus(422)->assertJsonValidationErrors('pago.monto');
        // Número de recibo repetido: también se rechaza la inscripción.
        $this->crearPago($this->crearInscripcion($this->crearAlumno('Previo', $this->casa, $this->crearTutor('T3', $this->casa), 'LOPM900215MCSPRR01'), $this->curso, 'F-PREVIO'), 500, 'REC-USADO');
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['pago' => ['fecha_pago' => '2026-12-02', 'metodo_pago' => 'EFECTIVO', 'numero_recibo' => 'REC-USADO']]))
            ->assertStatus(422)->assertJsonValidationErrors('pago.numero_recibo');
        $this->assertSame(0, Inscripcion::where('id_alumno', $this->alumno->id_alumno)->count());
        $this->assertSame(1, Pago::count());
    }

    // ------------------------------------------------- Beca completa

    public function test_con_beca_completa_no_se_pide_ni_se_registra_pago(): void
    {
        // Sin pago: se inscribe y ya cuenta como pagada.
        $this->actingAs($this->director)->post('/inscripciones', $this->datosInscripcion(['situacion_pago' => 'BECADO', 'costo_acordado' => 0]))
            ->assertSessionHasNoErrors();
        $this->assertTrue(Inscripcion::sole()->estaPagada());
        $this->assertSame(0, Pago::count());
        Inscripcion::query()->delete();
        Modificacion::query()->delete();

        // Si de todos modos llega un pago, se rechaza y no se guarda nada.
        $this->actingAs($this->director)->post('/inscripciones', $this->datosConPago(['monto' => '0'], ['situacion_pago' => 'BECADO', 'costo_acordado' => 0]))
            ->assertSessionHasErrors('pago.monto');
        $this->nadaGuardado();
        $this->actingAs($this->director)->post('/inscripciones', $this->datosConPago([], ['situacion_pago' => 'BECADO', 'costo_acordado' => 0]))
            ->assertSessionHasErrors(['pago' => RegistroPagoService::MENSAJE_BECA_COMPLETA]);
        $this->nadaGuardado();

        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['situacion_pago' => 'BECADO', 'costo_acordado' => 0, 'pago' => ['fecha_pago' => '2026-12-02', 'metodo_pago' => 'EFECTIVO']]))
            ->assertStatus(422)->assertJsonPath('errors.pago.0', RegistroPagoService::MENSAJE_BECA_COMPLETA);
        $this->nadaGuardado();
    }

    // ------------------------------------------------- Permisos

    public function test_un_administrador_sin_el_area_pagos_no_registra_el_pago_desde_la_inscripcion(): void
    {
        $areas = array_values(array_diff(array_keys(PermisoAreaService::AREAS), ['pagos']));
        $admin = $this->crearAdministrador('sinpagos', areas: $areas);

        $this->actingAs($admin)->get('/inscripciones-nueva')->assertForbidden();
        $this->actingAs($admin)->post('/inscripciones', $this->datosConPago())->assertForbidden();
        Sanctum::actingAs($admin);
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['pago' => ['fecha_pago' => '2026-12-02', 'metodo_pago' => 'EFECTIVO']]))->assertForbidden();
        $this->assertFalse(app(RegistroPagoService::class)->puedeRegistrar($admin));
        $this->nadaGuardado();
    }

    public function test_con_la_seccion_de_pagos_oculta_no_aparece_el_boton_ni_se_acepta_el_pago(): void
    {
        config(['visibilidad.ocultas' => ['pagos']]);

        $this->actingAs($this->director)->get('/inscripciones-nueva')->assertOk()
            ->assertDontSee('id="boton_pago"', false)->assertDontSee('name="pago[fecha_pago]"', false);
        $this->actingAs($this->director)->post('/inscripciones', $this->datosConPago())->assertForbidden();
        Sanctum::actingAs($this->director);
        $this->postJson('/api/inscripciones', $this->datosInscripcion(['pago' => ['fecha_pago' => '2026-12-02', 'metodo_pago' => 'EFECTIVO']]))
            ->assertForbidden()->assertJsonPath('message', RegistroPagoService::MENSAJE_SIN_PERMISO);
        $this->nadaGuardado();
    }

    // ------------------------------------------------- Módulo de Pagos

    public function test_el_modulo_de_pagos_sigue_funcionando(): void
    {
        $inscripcion = $this->crearInscripcion($this->alumno, $this->curso, 'F-1');

        $this->actingAs($this->director)->get('/pagos-nuevo')->assertOk()->assertSee('F-1');
        $datos = ['id_inscripcion' => $inscripcion->id_inscripcion, 'fecha_pago' => '2026-12-02', 'monto' => 499, 'metodo_pago' => 'EFECTIVO'];
        $this->actingAs($this->director)->post('/pagos', $datos)->assertSessionHasErrors('monto');
        $this->actingAs($this->director)->post('/pagos', ['metodo_pago' => 'EFECTIVO'] + $datos)->assertSessionHasErrors('monto');
        $this->actingAs($this->director)->post('/pagos', ['monto' => 500, 'metodo_pago' => ''] + $datos)->assertSessionHasErrors('metodo_pago');

        $this->actingAs($this->director)->post('/pagos', ['monto' => 500] + $datos)
            ->assertRedirect(route('inscripciones.show', $inscripcion))->assertSessionHas('exito', 'Pago registrado correctamente.');
        $this->assertEquals(500, $inscripcion->fresh()->monto_pagado);
        $this->assertStringStartsWith('REC-', Pago::sole()->numero_recibo);
        $this->assertSame('Registró un pago de $500 para la inscripción folio F-1.', Modificacion::where('entidad', 'Pago')->value('descripcion'));

        // Un segundo pago se rechaza.
        $this->actingAs($this->director)->post('/pagos', ['monto' => 500] + $datos)
            ->assertSessionHasErrors(['id_inscripcion' => CobroInscripcionService::MENSAJE_PAGADA]);

        // API: con número de recibo propio.
        $otra = $this->crearInscripcion($this->crearAlumno('Otro', $this->casa, $this->crearTutor('Tutor2', $this->casa), 'LOPM900215MCSPRR01'), $this->curso, 'F-2');
        Sanctum::actingAs($this->director);
        $this->postJson('/api/pagos', ['id_inscripcion' => $otra->id_inscripcion, 'fecha_pago' => '2026-12-02', 'monto' => 400, 'metodo_pago' => 'EFECTIVO'])
            ->assertStatus(422)->assertJsonValidationErrors('monto');
        $this->postJson('/api/pagos', ['id_inscripcion' => $otra->id_inscripcion, 'fecha_pago' => '2026-12-02', 'monto' => 500, 'metodo_pago' => 'DEPOSITO', 'numero_recibo' => 'REC-API-1'])
            ->assertCreated()->assertJsonPath('numero_recibo', 'REC-API-1')->assertJsonPath('id_usuario_recibio', $this->director->id_usuario);
        $this->postJson('/api/pagos', ['id_inscripcion' => $otra->id_inscripcion, 'fecha_pago' => '2026-12-02', 'monto' => 500, 'metodo_pago' => 'DEPOSITO'])
            ->assertStatus(422)->assertJsonPath('errors.id_inscripcion.0', CobroInscripcionService::MENSAJE_PAGADA);
        $this->assertEquals(500, $otra->fresh()->monto_pagado);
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
