<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

class LoginApiLimiteIntentosTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const CONTRASENA = 'Correcta-2026';

    /** Una IP dentro de los rangos de Cloudflare (104.16.0.0/13). */
    private const IP_CLOUDFLARE = '104.23.111.72';

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEsquemaDeUsuarios();
        $this->crearUsuario('usuario.a', self::CONTRASENA);
        $this->crearUsuario('usuario.b', self::CONTRASENA);
    }

    private function intentar(string $login, string $contrasena)
    {
        return $this->postJson('/api/login', ['login' => $login, 'contrasena' => $contrasena]);
    }

    private function fallar(string $login, int $veces): void
    {
        for ($i = 1; $i <= $veces; $i++) {
            $this->intentar($login, 'incorrecta')
                ->assertStatus(401)
                ->assertJson(['message' => 'Credenciales incorrectas']);
        }
    }

    public function test_bloquea_al_sexto_intento_fallido_con_429(): void
    {
        $this->fallar('usuario.a', 5);

        $respuesta = $this->intentar('usuario.a', self::CONTRASENA);

        $respuesta->assertStatus(429)->assertHeader('Retry-After');
        $this->assertMatchesRegularExpression(
            '/^Demasiados intentos\. Intenta de nuevo en \d+ segundos\.$/',
            $respuesta->json('message')
        );
        $this->assertArrayNotHasKey('token', $respuesta->json());
    }

    public function test_el_usuario_b_puede_entrar_mientras_a_esta_bloqueado(): void
    {
        $this->fallar('usuario.a', 5);
        $this->intentar('usuario.a', 'incorrecta')->assertStatus(429);

        $this->intentar('usuario.b', self::CONTRASENA)
            ->assertOk()
            ->assertJsonPath('usuario.usuario_login', 'usuario.b')
            ->assertJsonStructure(['token']);
    }

    public function test_un_login_correcto_reinicia_el_contador(): void
    {
        $this->fallar('usuario.a', 4);
        $this->intentar('usuario.a', self::CONTRASENA)->assertOk();

        // Sin el reinicio llevaría 8 fallos y el quinto de esta serie ya daría 429.
        $this->fallar('usuario.a', 5);
        $this->intentar('usuario.a', self::CONTRASENA)->assertStatus(429);
    }

    public function test_detras_de_cloudflare_el_limite_usa_la_ip_real_del_visitante(): void
    {
        $desde = fn (string $ipVisitante) => $this
            ->withServerVariables(['REMOTE_ADDR' => self::IP_CLOUDFLARE])
            ->withHeader('X-Forwarded-For', $ipVisitante);

        for ($i = 1; $i <= 5; $i++) {
            $desde('203.0.113.10')->postJson('/api/login', ['login' => 'usuario.a', 'contrasena' => 'incorrecta'])->assertStatus(401);
        }
        $desde('203.0.113.10')->postJson('/api/login', ['login' => 'usuario.a', 'contrasena' => self::CONTRASENA])->assertStatus(429);

        // Otro visitante que llega por el mismo nodo de Cloudflare no hereda el bloqueo.
        $desde('203.0.113.20')->postJson('/api/login', ['login' => 'usuario.a', 'contrasena' => self::CONTRASENA])->assertOk();
    }

    public function test_fuera_de_cloudflare_no_se_confia_en_x_forwarded_for(): void
    {
        // Conexión directa (no es IP de Cloudflare): cambiar X-Forwarded-For no evita el bloqueo.
        for ($i = 1; $i <= 6; $i++) {
            $respuesta = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
                ->withHeader('X-Forwarded-For', "203.0.113.{$i}")
                ->postJson('/api/login', ['login' => 'usuario.a', 'contrasena' => 'incorrecta']);
        }

        $respuesta->assertStatus(429);
    }
}
