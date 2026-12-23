<?php

/*
 * Comandos de consola (Artisan) definidos con closures. Solo contiene el
 * comando de ejemplo de Laravel; el sistema no define comandos propios.
 */

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
