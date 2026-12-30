<?php

namespace Tests\Feature\Recorrido;

use App\Models\Usuario;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/**
 * Base del recorrido completo de SIGREC.
 *
 * - Corre contra la base MySQL real de pruebas (conecuelta_pruebas, definida en
 *   .env.testing) para que las vistas y procedimientos almacenados también se
 *   prueben. phpunit.xml fuerza SQLite en memoria, así que aquí se vuelven a
 *   poner los valores DB_* de .env.testing antes de arrancar la aplicación.
 * - El escenario (casas, directores, maestros, cursos, alumnos, pagos...) se
 *   arma UNA vez por ejecución, a través de los formularios del sistema, y se
 *   guarda (commit). Cada prueba corre dentro de una transacción que se
 *   deshace al terminar, así que lo que una prueba cambie no afecta a otra.
 * - Nunca toca la base de trabajo (conecuelta_db): si la conexión no apunta a
 *   conecuelta_pruebas, se detiene.
 */
abstract class RecorridoTestCase extends TestCase
{
    use ConstruyeEscenario;

    /** Contraseña inventada de todos los usuarios del recorrido. */
    public const CONTRASENA = 'Recorrido-Prueba-2026';

    public const BASE_PRUEBAS = 'conecuelta_pruebas';

    /** ¿Ya se armó el escenario en esta ejecución? */
    protected static bool $escenarioListo = false;

    /** Ids y datos del escenario, por clave (ver ConstruyeEscenario). */
    protected static array $e = [];

    public function createApplication()
    {
        $archivo = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'.env.testing';
        if (! is_file($archivo)) {
            throw new RuntimeException('Falta .env.testing: el recorrido necesita la base conecuelta_pruebas.');
        }

        // Los valores DB_* de .env.testing ganan sobre los de phpunit.xml (SQLite)
        // solo mientras arranca la aplicación; luego se restauran los originales
        // para no afectar a las demás pruebas del proyecto, que usan SQLite.
        $valores = Dotenv::parse(file_get_contents($archivo));
        $claves = array_unique(array_merge(array_filter(array_keys($valores), fn ($c) => str_starts_with($c, 'DB_')), ['DB_URL']));
        $originales = [];
        foreach ($claves as $clave) {
            $originales[$clave] = [getenv($clave), $_ENV[$clave] ?? null, $_SERVER[$clave] ?? null];
            $valor = $valores[$clave] ?? null;
            if ($valor === null) {
                putenv($clave);
                unset($_ENV[$clave], $_SERVER[$clave]);
            } else {
                putenv("{$clave}={$valor}");
                $_ENV[$clave] = $_SERVER[$clave] = $valor;
            }
        }

        try {
            return parent::createApplication();
        } finally {
            foreach ($originales as $clave => [$env, $envArr, $server]) {
                $env === false ? putenv($clave) : putenv("{$clave}={$env}");
                if ($envArr === null) {
                    unset($_ENV[$clave]);
                } else {
                    $_ENV[$clave] = $envArr;
                }
                if ($server === null) {
                    unset($_SERVER[$clave]);
                } else {
                    $_SERVER[$clave] = $server;
                }
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $base = DB::connection()->getDatabaseName();
        if (DB::connection()->getDriverName() !== 'mysql' || $base !== self::BASE_PRUEBAS) {
            throw new RuntimeException('El recorrido solo corre en la base '.self::BASE_PRUEBAS." (se conectó a {$base}).");
        }

        // Disco privado falso que se conserva entre pruebas (documentos de maestros).
        if (! static::$escenarioListo) {
            Storage::fake('local');
        }
        Storage::persistentFake('local');

        if (! static::$escenarioListo) {
            $this->construirEscenario();
            static::$escenarioListo = true;
        }

        // Cada prueba trabaja dentro de una transacción que se deshace al final.
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(function () {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        });
    }

    // -----------------------------------------------------------------
    // Perfiles
    // -----------------------------------------------------------------

    /**
     * Perfiles con sesión del recorrido y la clave de su usuario en $e.
     * "maestro_a" no puede iniciar sesión: se usa para comprobar que una sesión
     * o un token suyo (por ejemplo, de antes del cambio) se rechaza.
     */
    public const PERFILES = [
        'general' => 'admin_general',
        'admin_casas' => 'admin_casas',
        'admin_sin_pagos' => 'admin_sin_pagos',
        'director_a' => 'director_a',
        'director_b' => 'director_b',
        'maestro_a' => 'maestro_a1',
    ];

    protected function usuario(string $perfil): Usuario
    {
        $clave = self::PERFILES[$perfil] ?? $perfil;

        return Usuario::findOrFail(static::$e[$clave]);
    }

    /** Inicia sesión web como el perfil (o sale, si es "visitante"). */
    protected function comoWeb(string $perfil): static
    {
        $this->app['auth']->forgetGuards();
        if ($perfil !== 'visitante') {
            $this->actingAs($this->usuario($perfil), 'web');
        }

        return $this;
    }

    /** Autentica la API con Sanctum como el perfil (o sin token, si es "visitante"). */
    protected function comoApi(string $perfil): static
    {
        $this->app['auth']->forgetGuards();
        if ($perfil !== 'visitante') {
            Sanctum::actingAs($this->usuario($perfil), ['*']);
        }

        return $this;
    }

    /**
     * Clasifica una respuesta: "ok" (200), "bloq" (403/404),
     * "login" (redirige a /login o 401) u "otro:<código>".
     */
    protected function clasificar(TestResponse $r): string
    {
        $codigo = $r->getStatusCode();

        return match (true) {
            $codigo === 200 => 'ok',
            in_array($codigo, [403, 404], true) => 'bloq',
            $codigo === 401 => 'login',
            $r->isRedirect() && str_ends_with(parse_url((string) $r->headers->get('Location'), PHP_URL_PATH) ?? '', '/login') => 'login',
            $r->isRedirect() => 'redirige:'.parse_url((string) $r->headers->get('Location'), PHP_URL_PATH),
            default => 'otro:'.$codigo,
        };
    }

    /** Afirma que la respuesta es 403 o 404. */
    protected function assertBloqueado(TestResponse $r, string $que): void
    {
        $this->assertContains($r->getStatusCode(), [403, 404], "{$que}: se esperaba 403/404 y respondió {$r->getStatusCode()}.");
    }

    /**
     * Texto legible de un PDF de dompdf: descomprime los flujos y junta las
     * cadenas de los operadores de texto.
     */
    protected function textoDelPdf(string $pdf): string
    {
        $texto = '';
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $flujos);
        foreach ($flujos[1] as $flujo) {
            $plano = @gzuncompress($flujo);
            if ($plano === false) {
                $plano = $flujo;
            }
            preg_match_all('/\((?:\\\\.|[^\\\\)])*\)/s', $plano, $cadenas);
            foreach ($cadenas[0] as $cadena) {
                $valor = stripcslashes(substr($cadena, 1, -1));
                // Con fuentes incrustadas dompdf escribe el texto en UTF-16BE.
                if (str_contains($valor, "\0") && strlen($valor) % 2 === 0) {
                    $valor = mb_convert_encoding($valor, 'UTF-8', 'UTF-16BE');
                }
                $texto .= $valor;
            }
            $texto .= ' ';
        }

        return $texto;
    }

    /** Guarda un resultado para el reporte (matriz de acceso, reglas...). */
    protected function anotar(string $archivo, array $fila): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sigrec-recorrido';
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir.DIRECTORY_SEPARATOR.$archivo, json_encode($fila, JSON_UNESCAPED_UNICODE).PHP_EOL, FILE_APPEND);
    }
}
