<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreaEsquemaDeUsuarios;
use Tests\TestCase;

class LoginWebLimiteIntentosTest extends TestCase
{
    use CreaEsquemaDeUsuarios;
    use RefreshDatabase;

    private const CONTRASENA = 'Correcta-2026';

    protected function setUp(): void
    {
        parent::setUp();

        $this->crearEsquemaDeUsuarios();
        $this->crearUsuario('usuario.a', self::CONTRASENA);
        $this->crearUsuario('usuario.b', self::CONTRASENA);
    }

    private function intentar(string $login, string $contrasena)
    {
        return $this->from('/login')->post('/login', ['login' => $login, 'contrasena' => $contrasena]);
    }

    /**
     * Falla $veces seguidas (desde un contador en cero) y comprueba que el
     * mensaje indique los intentos que quedan: 4, 3, 2, 1 y luego la espera.
     */
    private function fallar(string $login, int $veces): void
    {
        for ($i = 1; $i <= $veces; $i++) {
            $this->intentar($login, 'incorrecta')
                ->assertRedirect('/login')
                ->assertSessionHasErrors('login');

            $restantes = 5 - $i;
            $esperado = match (true) {
                $restantes === 0 => '/^Usuario o contraseña incorrectos\. No te quedan intentos: espera \d+ segundos\.$/',
                $restantes === 1 => '/^Usuario o contraseña incorrectos\. Te queda 1 intento\.$/',
                default => "/^Usuario o contraseña incorrectos\\. Te quedan {$restantes} intentos\\.$/",
            };
            $this->assertMatchesRegularExpression($esperado, session('errors')->first('login'));
        }
    }

    public function test_bloquea_al_sexto_intento_fallido(): void
    {
        $this->fallar('usuario.a', 5);

        // El sexto intento queda bloqueado aunque ahora la contraseña sea correcta.
        $respuesta = $this->intentar('usuario.a', self::CONTRASENA);

        $respuesta->assertRedirect('/login')->assertSessionHasErrors('login');
        $this->assertMatchesRegularExpression(
            '/^Demasiados intentos\. Intenta de nuevo en \d+ segundos\.$/',
            session('errors')->first('login')
        );
        $this->assertGuest();
    }

    public function test_el_usuario_b_puede_entrar_mientras_a_esta_bloqueado(): void
    {
        $this->fallar('usuario.a', 5);
        $this->intentar('usuario.a', 'incorrecta')->assertSessionHasErrors('login');
        $this->assertStringStartsWith('Demasiados intentos', session('errors')->first('login'));

        $this->intentar('usuario.b', self::CONTRASENA)
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        $this->assertSame('usuario.b', auth()->user()->usuario_login);
    }

    public function test_un_login_correcto_reinicia_el_contador(): void
    {
        $this->fallar('usuario.a', 4);

        $this->intentar('usuario.a', self::CONTRASENA)->assertRedirect(route('dashboard'));
        $this->post('/logout');
        $this->assertGuest();

        // Sin el reinicio llevaría 8 fallos y el quinto de esta serie ya estaría bloqueado.
        $this->fallar('usuario.a', 5);
        $this->intentar('usuario.a', self::CONTRASENA)->assertSessionHasErrors('login');
        $this->assertStringStartsWith('Demasiados intentos', session('errors')->first('login'));
    }

    /**
     * Ya no hay casilla "Recordarme": la tabla usuario no tiene remember_token
     * y, si llega "recordar" (formulario viejo), se ignora en vez de dar error 500.
     */
    public function test_sin_casilla_recordarme_y_si_llega_recordar_se_ignora(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('Recordarme')->assertDontSee('name="recordar"', false);

        $this->post('/login', ['login' => 'usuario.a', 'contrasena' => self::CONTRASENA, 'recordar' => '1'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->assertEmpty(collect($this->app['cookie']->getQueuedCookies())->filter(fn ($c) => str_starts_with($c->getName(), 'remember_web_')));
    }
}
