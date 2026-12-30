<?php

namespace Tests\Feature;

use App\Models\Alumno;
use App\Models\Asistencia;
use App\Models\CasaCultura;
use App\Models\Constancia;
use App\Models\Director;
use App\Models\Inscripcion;
use App\Models\Maestro;
use App\Models\Modificacion;
use App\Models\Pago;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\EliminacionDefinitivaService;
use App\Services\RegistroModificacionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * "Eliminar definitivamente": solo el administrador general, solo a personas
 * ya dadas de baja, con motivo y confirmación. Borra a la persona, sus
 * archivos y (si es alumno) sus inscripciones, asistencias, reconocimientos
 * y pagos; conserva la bitácora, los pagos que registró y los
 * reconocimientos que firmó, con su nombre guardado.
 */
class EliminacionDefinitivaTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private Usuario $general;

    private Usuario $adminConAreas;

    private CasaCultura $casa;

    private Director $director;

    private Maestro $maestro;

    private Tutor $tutor;

    private Alumno $alumno;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->crearEsquemaAcademico();

        $this->general = $this->crearAdministrador('general', general: true);
        $this->adminConAreas = $this->crearAdministrador('admin.areas');
        $this->casa = $this->crearCasa('Casa Centro');
        $this->director = $this->crearDirector('directora', $this->casa);
        $this->maestro = $this->crearMaestro('maestro', $this->casa);
        $this->tutor = $this->crearTutor('TutorUno', $this->casa);
        $this->alumno = $this->crearAlumno('AlumnoUno', $this->casa, $this->tutor, 'AAAA000101HCSXXXA1');
    }

    private function darDeBaja(Usuario|Tutor $registro): void
    {
        $registro->forceFill(['estado' => 'INACTIVO', 'fecha_baja' => now(), 'motivo_baja' => 'Prueba'])->save();
    }

    // ------------------------------------------- Solo el general

    public function test_solo_el_general_ve_el_boton_y_puede_eliminar(): void
    {
        $this->darDeBaja($this->alumno->usuario);
        $url = route('personas.eliminar', ['alumno', $this->alumno->id_alumno]);
        $datos = ['motivo_eliminacion' => 'Duplicado', 'confirmacion' => 'AlumnoUno Prueba'];

        // El general ve el botón en la ficha y la pantalla de confirmación.
        $this->actingAs($this->general)->get("/alumnos/{$this->alumno->id_alumno}")->assertOk()->assertSee('Eliminar definitivamente');
        $this->actingAs($this->general)->get(route('personas.eliminar.confirmar', ['alumno', $this->alumno->id_alumno]))
            ->assertOk()->assertSee('Esta acción no se puede deshacer.')->assertSee('escribe el nombre completo')->assertSee('AlumnoUno Prueba');

        // Nadie más: ni lo ve ni lo puede usar (web y API).
        foreach ([$this->adminConAreas, $this->director->usuario] as $otro) {
            $this->actingAs($otro)->get("/alumnos/{$this->alumno->id_alumno}")->assertOk()->assertDontSee('Eliminar definitivamente');
            $this->actingAs($otro)->get(route('personas.eliminar.confirmar', ['alumno', $this->alumno->id_alumno]))->assertForbidden();
            $this->actingAs($otro)->delete($url, $datos)->assertForbidden();

            Sanctum::actingAs($otro);
            $this->deleteJson("/api/alumnos/{$this->alumno->id_alumno}?definitivo=1", $datos)->assertForbidden();
        }
        $this->assertDatabaseHas('alumno', ['id_alumno' => $this->alumno->id_alumno]);

        // El general sí.
        Sanctum::actingAs($this->general);
        $this->deleteJson("/api/alumnos/{$this->alumno->id_alumno}?definitivo=1", $datos)->assertOk();
        $this->assertDatabaseMissing('alumno', ['id_alumno' => $this->alumno->id_alumno]);
        $this->assertDatabaseMissing('usuario', ['id_usuario' => $this->alumno->id_alumno]);
    }

    // ------------------------------------------- Requisitos

    public function test_no_se_elimina_a_una_persona_activa(): void
    {
        $this->actingAs($this->general)->get("/maestros/{$this->maestro->id_maestro}")
            ->assertOk()->assertSee('Primero da de baja a esta persona');

        $this->actingAs($this->general)->from('/maestros')
            ->delete(route('personas.eliminar', ['maestro', $this->maestro->id_maestro]), ['motivo_eliminacion' => 'X', 'confirmacion' => 'Prueba Maestro'])
            ->assertSessionHas('error', EliminacionDefinitivaService::MENSAJE_ACTIVA);

        Sanctum::actingAs($this->general);
        $this->deleteJson("/api/maestros/{$this->maestro->id_maestro}?definitivo=1", ['motivo_eliminacion' => 'X', 'confirmacion' => 'Prueba Maestro'])
            ->assertStatus(422)->assertJson(['message' => EliminacionDefinitivaService::MENSAJE_ACTIVA]);

        $this->assertDatabaseHas('maestro', ['id_maestro' => $this->maestro->id_maestro]);
    }

    public function test_sin_motivo_o_sin_confirmacion_no_se_elimina(): void
    {
        $this->darDeBaja($this->alumno->usuario);
        $url = route('personas.eliminar', ['alumno', $this->alumno->id_alumno]);

        $this->actingAs($this->general)->from('/alumnos')->delete($url, ['confirmacion' => 'AlumnoUno Prueba'])
            ->assertSessionHasErrors('motivo_eliminacion');
        $this->actingAs($this->general)->from('/alumnos')->delete($url, ['motivo_eliminacion' => 'Duplicado'])
            ->assertSessionHasErrors('confirmacion');
        $this->actingAs($this->general)->from('/alumnos')->delete($url, ['motivo_eliminacion' => 'Duplicado', 'confirmacion' => 'otro-usuario'])
            ->assertSessionHasErrors(['confirmacion' => EliminacionDefinitivaService::MENSAJE_CONFIRMACION]);

        Sanctum::actingAs($this->general);
        $this->deleteJson("/api/alumnos/{$this->alumno->id_alumno}?definitivo=1", ['motivo_eliminacion' => 'Duplicado', 'confirmacion' => 'otro'])
            ->assertStatus(422)->assertJsonValidationErrors('confirmacion');

        $this->assertDatabaseHas('alumno', ['id_alumno' => $this->alumno->id_alumno]);
    }

    public function test_impedimentos_maestro_con_cursos_tutor_con_alumnos_y_el_general_a_si_mismo(): void
    {
        $this->crearCurso('Taller', $this->casa, $this->maestro);
        $this->darDeBaja($this->maestro->usuario);
        $this->darDeBaja($this->tutor);
        Sanctum::actingAs($this->general);

        $this->deleteJson("/api/maestros/{$this->maestro->id_maestro}?definitivo=1", ['motivo_eliminacion' => 'X', 'confirmacion' => 'Prueba Maestro'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Este maestro tiene 1 curso(s) asignado(s). Reasigna sus cursos a otro maestro y vuelve a intentarlo.']);

        $this->deleteJson("/api/tutores/{$this->tutor->id_tutor}?definitivo=1", ['motivo_eliminacion' => 'X', 'confirmacion' => 'TutorUno Prueba'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'Este tutor tiene 1 alumno(s). Reasigna o elimina primero a sus alumnos.']);

        $this->deleteJson("/api/administradores/{$this->general->id_usuario}?definitivo=1", ['motivo_eliminacion' => 'X', 'confirmacion' => 'general'])
            ->assertStatus(422)->assertJson(['message' => EliminacionDefinitivaService::MENSAJE_A_SI_MISMO]);

        $this->assertDatabaseHas('maestro', ['id_maestro' => $this->maestro->id_maestro]);
        $this->assertDatabaseHas('tutor', ['id_tutor' => $this->tutor->id_tutor]);
    }

    // ------------------------------------------- Qué borra y qué conserva

    public function test_al_eliminar_un_alumno_se_borran_sus_datos_y_archivos(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('alumnos/foto.jpg', 'foto');
        $this->alumno->forceFill(['foto' => 'alumnos/foto.jpg'])->save();

        $curso = $this->crearCurso('Taller', $this->casa, $this->maestro);
        $inscripcion = $this->crearInscripcion($this->alumno, $curso, 'FOLIO-0001');
        $pago = $this->crearPago($inscripcion, 1500, 'REC-0001');
        Asistencia::create(['id_inscripcion' => $inscripcion->id_inscripcion, 'fecha_clase' => '2026-02-01', 'presente' => true]);
        Constancia::create(['id_inscripcion' => $inscripcion->id_inscripcion, 'fecha_emision' => '2026-07-01', 'codigo_verificacion' => 'COD-1', 'firmado_por' => $this->director->id_director]);
        $this->darDeBaja($this->alumno->usuario);

        $this->actingAs($this->general)->get(route('personas.eliminar.confirmar', ['alumno', $this->alumno->id_alumno]))
            ->assertOk()->assertSee('Pagos: 1 por $1,500.00')->assertSee('Inscripciones: 1');

        $this->actingAs($this->general)
            ->delete(route('personas.eliminar', ['alumno', $this->alumno->id_alumno]), ['motivo_eliminacion' => 'Registro duplicado', 'confirmacion' => ' ALUMNOUNO PRUEBA '])
            ->assertRedirect(route('alumnos.index'))->assertSessionHas('exito');

        $this->assertDatabaseMissing('alumno', ['id_alumno' => $this->alumno->id_alumno]);
        $this->assertDatabaseMissing('usuario', ['id_usuario' => $this->alumno->id_alumno]);
        $this->assertSame(0, Inscripcion::count());
        $this->assertSame(0, Pago::where('id_pago', $pago->id_pago)->count());
        $this->assertSame(0, Asistencia::count());
        $this->assertSame(0, Constancia::count());
        Storage::disk('local')->assertMissing('alumnos/foto.jpg');

        // La bitácora anota rol, nombre, casa, motivo y cantidades, sin datos sensibles.
        $registro = Modificacion::where('accion', 'ELIMINAR')->sole();
        $this->assertStringContainsString('alumno AlumnoUno Prueba', $registro->descripcion);
        $this->assertStringContainsString('Casa Centro', $registro->descripcion);
        $this->assertStringContainsString('Registro duplicado', $registro->descripcion);
        $this->assertStringContainsString('1 pago(s) por $1,500.00', $registro->descripcion);
        $this->assertStringNotContainsString('AAAA000101HCSXXXA1', $registro->descripcion);
    }

    public function test_al_eliminar_a_quien_registro_pagos_y_firmo_se_conserva_con_su_nombre(): void
    {
        // El director registra un pago, firma un reconocimiento y deja cambios en la bitácora.
        $curso = $this->crearCurso('Taller', $this->casa, $this->maestro);
        $inscripcion = $this->crearInscripcion($this->alumno, $curso, 'FOLIO-0001');
        $pago = Pago::create(['id_inscripcion' => $inscripcion->id_inscripcion, 'fecha_pago' => '2026-01-15', 'monto' => 500,
            'numero_recibo' => 'REC-0001', 'id_usuario_recibio' => $this->director->id_director]);
        $constancia = Constancia::create(['id_inscripcion' => $inscripcion->id_inscripcion, 'fecha_emision' => '2026-07-01',
            'codigo_verificacion' => 'COD-1', 'firmado_por' => $this->director->id_director]);
        app(RegistroModificacionService::class)->registrar($this->director->usuario, 'CREAR', 'Curso', 'Creó el curso Taller');

        $this->assertSame('Prueba Directora', $pago->fresh()->nombre_recibio);
        $this->assertSame('Prueba Directora', $constancia->fresh()->nombre_firmante);

        Storage::fake('local');
        $this->darDeBaja($this->director->usuario);
        $this->actingAs($this->general)
            ->delete(route('personas.eliminar', ['director', $this->director->id_director]), ['motivo_eliminacion' => 'Registro de prueba', 'confirmacion' => 'directora'])
            ->assertRedirect(route('directores.index'));

        $this->assertDatabaseMissing('usuario', ['id_usuario' => $this->director->id_director]);
        $this->assertDatabaseMissing('director', ['id_director' => $this->director->id_director]);

        // Se conserva todo lo que hizo, con su nombre y la marca "(eliminado)".
        $this->assertSame('Prueba Directora (eliminado)', Pago::find($pago->id_pago)->nombreDeQuienLoHizo());
        $this->assertSame('Prueba Directora (eliminado)', Constancia::find($constancia->id_constancia)->nombreDeQuienLoHizo());
        $cambio = Modificacion::where('descripcion', 'Creó el curso Taller')->sole();
        $this->assertSame('Prueba Directora', $cambio->nombre_usuario);

        // Y se ve en el historial general, con filtro por la persona eliminada.
        $this->actingAs($this->general)->get('/modificaciones')->assertOk()->assertSee('Prueba Directora (eliminado)');
        $this->actingAs($this->general)->get('/modificaciones?eliminado=Prueba+Directora')->assertOk()
            ->assertSee('Creó el curso Taller')->assertDontSee('Eliminó definitivamente');
        $this->actingAs($this->general)->get('/modificaciones?accion=ELIMINAR')->assertOk()
            ->assertSee('Eliminó definitivamente')->assertDontSee('Creó el curso Taller');
    }

    public function test_al_eliminar_un_maestro_se_borran_sus_documentos(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('maestros/ine.pdf', 'ine');
        Storage::disk('local')->put('maestros/foto.jpg', 'foto');
        $this->maestro->forceFill(['ine_documento' => 'maestros/ine.pdf', 'foto' => 'maestros/foto.jpg'])->save();
        $this->darDeBaja($this->maestro->usuario);

        Sanctum::actingAs($this->general);
        $this->deleteJson("/api/maestros/{$this->maestro->id_maestro}?definitivo=1", ['motivo_eliminacion' => 'Prueba', 'confirmacion' => 'Prueba Maestro'])
            ->assertOk();

        $this->assertDatabaseMissing('maestro', ['id_maestro' => $this->maestro->id_maestro]);
        Storage::disk('local')->assertMissing(['maestros/ine.pdf', 'maestros/foto.jpg']);
    }
}
