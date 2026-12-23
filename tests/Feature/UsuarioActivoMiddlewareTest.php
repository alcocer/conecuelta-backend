<?php

namespace Tests\Feature;

use App\Http\Middleware\VerificarUsuarioActivo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Regla 3: en cada petición autenticada el usuario debe seguir ACTIVO; si
 * no, se cierra su sesión web y se borran sus tokens de Sanctum.
 */
class UsuarioActivoMiddlewareTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEsquemaDeUsuarios();
    }

    public function test_web_cierra_la_sesion_y_borra_los_tokens_de_un_usuario_desactivado(): void
    {
        $usuario = $this->crearAdministrador('admin');
        $usuario->createToken('app-movil');
        $usuario->update(['estado' => 'INACTIVO']);

        $this->actingAs($usuario->fresh())->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['login' => VerificarUsuarioActivo::MENSAJE_INACTIVO]);

        $this->assertGuest('web');
        $this->assertSame(0, $usuario->tokens()->count());
    }

    public function test_api_rechaza_y_borra_todos_los_tokens_de_un_usuario_desactivado(): void
    {
        $usuario = $this->crearAdministrador('admin');
        $token = $usuario->createToken('uno')->plainTextToken;
        $usuario->createToken('dos');
        $usuario->update(['estado' => 'INACTIVO']);

        $this->withToken($token)->getJson('/api/me')
            ->assertStatus(401)
            ->assertJson(['message' => VerificarUsuarioActivo::MENSAJE_INACTIVO]);

        $this->assertSame(0, $usuario->tokens()->count());
    }

    public function test_api_un_usuario_activo_sigue_entrando(): void
    {
        $usuario = $this->crearAdministrador('admin');
        $token = $usuario->createToken('uno')->plainTextToken;

        $this->withToken($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('usuario.usuario_login', 'admin');

        $this->assertSame(1, $usuario->tokens()->count());
    }
}
