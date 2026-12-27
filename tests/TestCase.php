<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Las vistas cargan resources/js/app.js con @vite; las pruebas no
        // necesitan los archivos compilados (npm run build).
        $this->withoutVite();
    }
}
