<?php

namespace Tests\Feature;

use App\Http\Middleware\VerificarUsuarioActivo;
use App\Models\CasaCultura;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

/**
 * Regla 2: un director con fecha_fin_cargo vencida no puede iniciar sesión
 * ni seguir accediendo.
 */
class DirectorCargoVencidoTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const CONTRASENA = 'Correcta-2026';

    private CasaCultura $casa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEsquemaDeUsuarios();
        $this->crearEsquemaDeCasasYDirectores();
        $this->casa = $this->crearCasa('Casa A');
    }

    public function test_web_no_deja_iniciar_sesion_con_el_cargo_vencido(): void
    {
        $this->crearDirector('vencido', $this->casa, 'ACTIVO', now()->subDay()->toDateString());

        $this->from('/login')->post('/login', ['login' => 'vencido', 'contrasena' => self::CONTRASENA])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['login' => VerificarUsuarioActivo::MENSAJE_CARGO_VENCIDO]);
        $this->assertGuest();
    }

    public function test_api_no_deja_iniciar_sesion_con_el_cargo_vencido(): void
    {
        $this->crearDirector('vencido', $this->casa, 'ACTIVO', now()->subDay()->toDateString());

        $this->postJson('/api/login', ['login' => 'vencido', 'contrasena' => self::CONTRASENA])
            ->assertStatus(403)
            ->assertJson(['message' => VerificarUsuarioActivo::MENSAJE_CARGO_VENCIDO])
            ->assertJsonMissingPath('token');
    }

    public function test_el_ultimo_dia_del_cargo_todavia_puede_entrar(): void
    {
        $this->crearDirector('hoy', $this->casa, 'ACTIVO', now()->toDateString());

        $this->postJson('/api/login', ['login' => 'hoy', 'contrasena' => self::CONTRASENA])
            ->assertOk()
            ->assertJsonStructure(['token']);
    }

    public function test_web_saca_al_director_con_sesion_abierta_cuando_vence_su_cargo(): void
    {
        $director = $this->crearDirector('director', $this->casa);
        $director->update(['fecha_fin_cargo' => now()->subDay()->toDateString()]);

        $this->actingAs($director->usuario->fresh())->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['login' => VerificarUsuarioActivo::MENSAJE_CARGO_VENCIDO]);
        $this->assertGuest('web');
    }

    public function test_api_rechaza_el_token_del_director_cuando_vence_su_cargo_y_lo_borra(): void
    {
        $director = $this->crearDirector('director', $this->casa);
        $token = $director->usuario->createToken('prueba')->plainTextToken;
        $director->update(['fecha_fin_cargo' => now()->subDay()->toDateString()]);

        $this->withToken($token)->getJson('/api/me')
            ->assertStatus(401)
            ->assertJson(['message' => VerificarUsuarioActivo::MENSAJE_CARGO_VENCIDO]);

        $this->assertSame(0, $director->usuario->tokens()->count());
    }
}
