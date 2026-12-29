<?php

namespace Tests\Feature;

use App\Models\CasaCultura;
use App\Models\Director;
use App\Models\Usuario;
use App\Services\AsignacionDirectorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Regla 1: una casa de cultura solo puede tener un director ACTIVO, y al
 * cambiar a un director de casa se libera el id_director de la anterior.
 */
class DirectorUnicoPorCasaTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private Usuario $admin;

    private CasaCultura $casaA;

    private CasaCultura $casaB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->admin = $this->crearAdministrador('admin');
        $this->casaA = $this->crearCasa('Casa A');
        $this->casaB = $this->crearCasa('Casa B');
    }

    private function datosNuevoDirector(CasaCultura $casa, string $login = 'nuevo.director'): array
    {
        return [
            'nombre' => 'Nuevo',
            'apellido_paterno' => 'Director',
            'usuario_login' => $login,
            'correo_electronico' => $login.'@prueba.test',
            'contrasena' => 'Correcta-2026',
            'telefono' => '9610000000',
            'numero_empleado' => 'EMP-'.$login,
            'area' => 'Casa de cultura',
            'id_casa_cultura' => $casa->id_casa_cultura,
        ];
    }

    // ---------------------------------------------------------------- Web

    public function test_web_rechaza_crear_un_director_en_una_casa_con_director_activo(): void
    {
        $actual = $this->crearDirector('director.a', $this->casaA);

        $this->actingAs($this->admin)->from('/directores/create')
            ->post('/directores', $this->datosNuevoDirector($this->casaA))
            ->assertRedirect('/directores/create')
            ->assertSessionHasErrors(['id_casa_cultura' => AsignacionDirectorService::MENSAJE_CASA_OCUPADA]);

        $this->assertDatabaseMissing('usuario', ['usuario_login' => 'nuevo.director']);
        $this->assertSame($actual->id_director, $this->casaA->fresh()->id_director);
    }

    public function test_web_permite_crear_si_el_director_anterior_esta_inactivo_o_con_cargo_vencido(): void
    {
        $this->crearDirector('inactivo.a', $this->casaA, 'INACTIVO');
        $this->crearDirector('vencido.b', $this->casaB, 'ACTIVO', now()->subDay()->toDateString());

        $this->actingAs($this->admin)->post('/directores', $this->datosNuevoDirector($this->casaA, 'nuevo.a'))
            ->assertRedirect(route('directores.index'))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/directores', $this->datosNuevoDirector($this->casaB, 'nuevo.b'))
            ->assertRedirect(route('directores.index'))->assertSessionHasNoErrors();

        $this->assertSame(Usuario::where('usuario_login', 'nuevo.a')->value('id_usuario'), $this->casaA->fresh()->id_director);
        $this->assertSame(Usuario::where('usuario_login', 'nuevo.b')->value('id_usuario'), $this->casaB->fresh()->id_director);
    }

    public function test_web_rechaza_mover_un_director_a_una_casa_con_director_activo(): void
    {
        $this->crearDirector('director.a', $this->casaA);
        $directorB = $this->crearDirector('director.b', $this->casaB);

        $this->actingAs($this->admin)->from('/directores')
            ->put("/directores/{$directorB->id_director}", [
                'usuario_login' => 'director.b',
                'telefono' => '9610000000',
                'id_casa_cultura' => $this->casaA->id_casa_cultura,
            ])
            ->assertSessionHasErrors(['id_casa_cultura' => AsignacionDirectorService::MENSAJE_CASA_OCUPADA]);

        $this->assertSame($this->casaB->id_casa_cultura, $directorB->fresh()->id_casa_cultura);
    }

    public function test_web_rechaza_reactivar_a_un_director_si_su_casa_ya_tiene_otro_activo(): void
    {
        $inactivo = $this->crearDirector('inactivo.a', $this->casaA, 'INACTIVO');
        $this->crearDirector('activo.a', $this->casaA);

        $this->actingAs($this->admin)->from('/directores')
            ->put("/directores/{$inactivo->id_director}", ['usuario_login' => 'inactivo.a', 'telefono' => '9610000000', 'estado' => 'ACTIVO'])
            ->assertSessionHasErrors(['id_casa_cultura' => AsignacionDirectorService::MENSAJE_CASA_OCUPADA]);

        $this->assertSame('INACTIVO', $inactivo->usuario->fresh()->estado);
    }

    public function test_web_al_cambiar_de_casa_libera_el_id_director_de_la_casa_anterior(): void
    {
        $director = $this->crearDirector('director.a', $this->casaA);

        $this->actingAs($this->admin)
            ->put("/directores/{$director->id_director}", [
                'usuario_login' => 'director.a',
                'telefono' => '9610000000',
                'id_casa_cultura' => $this->casaB->id_casa_cultura,
            ])
            ->assertRedirect(route('directores.index'))->assertSessionHasNoErrors();

        $this->assertNull($this->casaA->fresh()->id_director);
        $this->assertSame($director->id_director, $this->casaB->fresh()->id_director);
        $this->assertSame($this->casaB->id_casa_cultura, $director->fresh()->id_casa_cultura);
    }

    // ---------------------------------------------------------------- API

    public function test_api_rechaza_crear_un_director_en_una_casa_con_director_activo(): void
    {
        $this->crearDirector('director.a', $this->casaA);
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/directores', $this->datosNuevoDirector($this->casaA))
            ->assertStatus(422)
            ->assertJsonPath('errors.id_casa_cultura.0', AsignacionDirectorService::MENSAJE_CASA_OCUPADA);

        $this->assertDatabaseMissing('usuario', ['usuario_login' => 'nuevo.director']);
    }

    public function test_api_rechaza_mover_un_director_a_una_casa_con_director_activo(): void
    {
        $this->crearDirector('director.a', $this->casaA);
        $directorB = $this->crearDirector('director.b', $this->casaB);
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/directores/{$directorB->id_director}", ['id_casa_cultura' => $this->casaA->id_casa_cultura])
            ->assertStatus(422)
            ->assertJsonPath('errors.id_casa_cultura.0', AsignacionDirectorService::MENSAJE_CASA_OCUPADA);
    }

    public function test_api_permite_mover_si_el_otro_director_se_desactiva_primero(): void
    {
        $directorA = $this->crearDirector('director.a', $this->casaA);
        $directorB = $this->crearDirector('director.b', $this->casaB);
        Sanctum::actingAs($this->admin);

        // Desactivar a A siempre se permite (es la salida que propone el mensaje).
        $this->putJson("/api/directores/{$directorA->id_director}", ['estado' => 'INACTIVO', 'motivo_baja' => 'Cambio de adscripción'])->assertOk();

        $this->putJson("/api/directores/{$directorB->id_director}", ['id_casa_cultura' => $this->casaA->id_casa_cultura])
            ->assertOk();

        $this->assertNull($this->casaB->fresh()->id_director);
        $this->assertSame($directorB->id_director, $this->casaA->fresh()->id_director);
        $this->assertSame(1, Director::activos()->where('id_casa_cultura', $this->casaA->id_casa_cultura)->count());
    }
}
