<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * La raíz del sitio no tiene contenido propio: manda al login.
     */
    public function test_la_raiz_redirige_al_login(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/login');
    }
}
