<?php

namespace Tests\Feature;

use App\Http\Middleware\VerificarUsuarioActivo;
use App\Models\Administrador;
use App\Services\AdministradorActivoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Regla 4: un administrador no puede desactivarse a sí mismo, y no se puede
 * desactivar ni eliminar al último administrador activo. Desde la Fase 4 la
 * sección Administradores es solo del administrador general, que tampoco se
 * puede desactivar ni eliminar.
 */
class AdministradorActivoTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores(); // bitácora (modificacion)
    }

    // ------------------------------------------- No desactivarse a sí mismo
    //
    // Quien entra a la sección es el general, y al general lo protege primero
    // su propia regla.

    public function test_web_un_administrador_no_puede_desactivarse_a_si_mismo(): void
    {
        $yo = $this->crearAdministrador('yo', general: true);
        $this->crearAdministrador('otro');

        $this->actingAs($yo)->from('/administradores')
            ->put("/administradores/{$yo->id_usuario}", ['usuario_login' => 'yo', 'telefono' => '9610000000', 'estado' => 'INACTIVO', 'motivo_baja' => 'Prueba'])
            ->assertRedirect('/administradores')
            ->assertSessionHas('error', AdministradorActivoService::MENSAJE_GENERAL);

        $this->assertSame('ACTIVO', $yo->fresh()->estado);
    }

    public function test_api_un_administrador_no_puede_desactivarse_a_si_mismo(): void
    {
        $yo = $this->crearAdministrador('yo', general: true);
        $this->crearAdministrador('otro');
        Sanctum::actingAs($yo);

        $this->putJson("/api/administradores/{$yo->id_usuario}", ['estado' => 'INACTIVO', 'motivo_baja' => 'Prueba'])
            ->assertStatus(422)
            ->assertJson(['message' => AdministradorActivoService::MENSAJE_GENERAL]);

        $this->assertSame('ACTIVO', $yo->fresh()->estado);
    }

    public function test_la_regla_de_no_desactivarse_sigue_en_el_servicio(): void
    {
        $yo = $this->crearAdministrador('yo');
        $this->crearAdministrador('otro');
        $administrador = Administrador::find($yo->id_usuario);

        $this->assertSame(AdministradorActivoService::MENSAJE_DESACTIVARSE,
            app(AdministradorActivoService::class)->motivoParaNoDesactivar($administrador, $yo));
    }

    public function test_si_puede_desactivar_a_otro_administrador_cuando_quedan_activos(): void
    {
        $yo = $this->crearAdministrador('yo', general: true);
        $otro = $this->crearAdministrador('otro');

        $this->actingAs($yo)
            ->put("/administradores/{$otro->id_usuario}", ['usuario_login' => 'otro', 'telefono' => '9610000000', 'estado' => 'INACTIVO', 'motivo_baja' => 'Cambio de área'])
            ->assertRedirect(route('administradores.index'))
            ->assertSessionHas('exito');

        $this->assertSame('INACTIVO', $otro->fresh()->estado);
    }

    // ------------------------------------------- Último administrador activo
    //
    // Con el middleware "activo" y la regla anterior, quien hace la petición
    // siempre es un administrador activo distinto del afectado, así que en
    // el uso normal siempre queda al menos uno. Para comprobar la protección
    // del último activo, la petición la hace un administrador INACTIVO con el
    // middleware desactivado (por ejemplo, una sesión abierta antes de que
    // se desactivara su cuenta).

    public function test_web_no_se_puede_desactivar_ni_eliminar_al_ultimo_administrador_activo(): void
    {
        $ultimo = $this->crearAdministrador('ultimo');
        $inactivo = $this->crearAdministrador('inactivo', 'INACTIVO', general: true);
        $this->withoutMiddleware(VerificarUsuarioActivo::class)->actingAs($inactivo);

        $this->from('/administradores')
            ->put("/administradores/{$ultimo->id_usuario}", ['usuario_login' => 'ultimo', 'telefono' => '9610000000', 'estado' => 'INACTIVO', 'motivo_baja' => 'Prueba'])
            ->assertSessionHas('error', AdministradorActivoService::MENSAJE_ULTIMO_ACTIVO);

        $this->from('/administradores')
            ->delete("/administradores/{$ultimo->id_usuario}")
            ->assertSessionHas('error', AdministradorActivoService::MENSAJE_ULTIMO_ACTIVO);

        $this->assertDatabaseHas('usuario', ['id_usuario' => $ultimo->id_usuario, 'estado' => 'ACTIVO']);
    }

    public function test_api_no_se_puede_desactivar_ni_eliminar_al_ultimo_administrador_activo(): void
    {
        $ultimo = $this->crearAdministrador('ultimo');
        $inactivo = $this->crearAdministrador('inactivo', 'INACTIVO', general: true);
        $this->withoutMiddleware(VerificarUsuarioActivo::class);
        Sanctum::actingAs($inactivo);

        $this->putJson("/api/administradores/{$ultimo->id_usuario}", ['estado' => 'INACTIVO', 'motivo_baja' => 'Prueba'])
            ->assertStatus(422)
            ->assertJson(['message' => AdministradorActivoService::MENSAJE_ULTIMO_ACTIVO]);

        $this->deleteJson("/api/administradores/{$ultimo->id_usuario}")
            ->assertStatus(422)
            ->assertJson(['message' => AdministradorActivoService::MENSAJE_ULTIMO_ACTIVO]);

        $this->assertDatabaseHas('usuario', ['id_usuario' => $ultimo->id_usuario, 'estado' => 'ACTIVO']);
    }

    // DELETE ya no borra: da de baja. La eliminación definitiva tiene sus
    // propias pruebas (EliminacionDefinitivaTest).
    public function test_si_se_puede_dar_de_baja_a_un_administrador_activo_cuando_queda_otro(): void
    {
        $yo = $this->crearAdministrador('yo', general: true);
        $otro = $this->crearAdministrador('otro');
        Sanctum::actingAs($yo);

        $this->deleteJson("/api/administradores/{$otro->id_usuario}", ['motivo_baja' => 'Terminó su comisión'])->assertOk();

        $this->assertDatabaseHas('usuario', ['id_usuario' => $otro->id_usuario, 'estado' => 'INACTIVO', 'motivo_baja' => 'Terminó su comisión']);
        $this->assertDatabaseHas('administrador', ['id_administrador' => $otro->id_usuario]);
    }
}
