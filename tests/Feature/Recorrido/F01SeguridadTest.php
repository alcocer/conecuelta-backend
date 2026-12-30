<?php

namespace Tests\Feature\Recorrido;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 2. Seguridad: bloqueo de login, usuarios inactivos, CSRF, subida de
 * archivos y contraseñas cifradas.
 */
class F01SeguridadTest extends RecorridoTestCase
{
    public function test_web_bloquea_tras_5_intentos_fallidos_sin_bloquear_a_otro_usuario(): void
    {
        $this->comoWeb('visitante');
        for ($i = 1; $i <= 5; $i++) {
            $this->from('/login')->post('/login', ['login' => 'rec_director_a', 'contrasena' => 'clave-equivocada'])->assertSessionHasErrors('login');
        }

        // El sexto intento, aun con la contraseña correcta, está bloqueado.
        $this->from('/login')->post('/login', ['login' => 'rec_director_a', 'contrasena' => self::CONTRASENA])->assertSessionHasErrors('login');
        $this->assertStringContainsString('Demasiados intentos', session('errors')->first('login'));
        $this->assertGuest();

        // Otro usuario entra sin problema.
        $this->from('/login')->post('/login', ['login' => 'rec_director_b', 'contrasena' => self::CONTRASENA])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->usuario('director_b'));
    }

    public function test_api_bloquea_tras_5_intentos_fallidos_sin_bloquear_a_otro_usuario(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/login', ['login' => 'rec_director_a', 'contrasena' => 'clave-equivocada'])->assertStatus(401);
        }
        $this->postJson('/api/login', ['login' => 'rec_director_a', 'contrasena' => self::CONTRASENA])->assertStatus(429)->assertHeader('Retry-After');

        $token = $this->postJson('/api/login', ['login' => 'rec_director_b', 'contrasena' => self::CONTRASENA])->assertOk()->json('token');
        $this->assertNotEmpty($token);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertOk();
    }

    public function test_usuario_inactivo_no_puede_entrar_y_pierde_su_sesion(): void
    {
        $e = static::$e;
        $this->comoWeb('general');
        $this->put("/administradores/{$e['admin_sin_pagos']}", ['usuario_login' => 'rec_admin_sin_pagos', 'telefono' => '9610000003', 'estado' => 'INACTIVO', 'motivo_baja' => 'Recorrido de pruebas'])->assertSessionHasNoErrors();

        $this->comoWeb('visitante');
        $this->from('/login')->post('/login', ['login' => 'rec_admin_sin_pagos', 'contrasena' => self::CONTRASENA])
            ->assertSessionHasErrors(['login' => 'Este usuario se encuentra inactivo.']);
        $this->assertGuest();
        $this->postJson('/api/login', ['login' => 'rec_admin_sin_pagos', 'contrasena' => self::CONTRASENA])->assertStatus(403);

        // Si ya tenía una sesión abierta, se la cierran.
        $this->comoWeb('admin_sin_pagos');
        $this->get('/dashboard')->assertRedirect('/login');
        $this->comoApi('admin_sin_pagos');
        $this->assertContains($this->getJson('/api/inscripciones')->getStatusCode(), [401, 403]);
    }

    public function test_formularios_protegidos_con_csrf(): void
    {
        // En pruebas Laravel desactiva el CSRF; se simula un entorno normal.
        $this->app->detectEnvironment(fn () => 'local');
        try {
            $this->comoWeb('visitante');
            $this->post('/login', ['login' => 'rec_director_a', 'contrasena' => self::CONTRASENA])->assertStatus(419);
            $this->assertGuest();

            $this->comoWeb('general');
            $this->post('/casas-cultura', ['nombre' => 'Casa sin token'])->assertStatus(419);
            $this->assertDatabaseMissing('casa_cultura', ['nombre' => 'Casa sin token']);

            $this->comoWeb('director_a');
            $this->delete('/pagos/'.static::$e['pago_a1'])->assertStatus(419);
            $this->assertDatabaseHas('pago', ['id_pago' => static::$e['pago_a1']]);
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }

        // Todos los formularios POST de las vistas llevan @csrf.
        $sinToken = [];
        foreach (glob(resource_path('views/**/*.blade.php')) ?: [] as $vista) {
            $contenido = file_get_contents($vista);
            preg_match_all('/<form\b[^>]*method=["\']post["\'][^>]*>(.*?)<\/form>/is', $contenido, $formularios);
            foreach ($formularios[1] as $i => $cuerpo) {
                if (! str_contains($cuerpo, '@csrf') && ! str_contains($cuerpo, 'csrf_field') && ! str_contains($cuerpo, '_token')) {
                    $sinToken[] = basename(dirname($vista)).'/'.basename($vista).' (formulario '.($i + 1).')';
                }
            }
        }
        $this->assertSame([], $sinToken, 'Formularios sin @csrf');
    }

    public function test_subida_de_archivos_solo_pdf_jpg_png_de_hasta_5_mb(): void
    {
        $this->comoWeb('director_a');
        $maestro = fn (string $login, array $archivos) => array_merge([
            'nombre' => 'Archivo', 'apellido_paterno' => 'Prueba', 'correo_electronico' => "rec.{$login}@ejemplo.com",
            'id_casa_cultura' => static::$e['casa_a'], 'telefono' => '9610000003',
        ], $archivos);

        $rechazos = [
            'ejecutable .exe' => UploadedFile::fake()->create('programa.exe', 10, 'application/x-msdownload'),
            'texto .txt' => UploadedFile::fake()->create('notas.txt', 10, 'text/plain'),
            'Word .docx' => UploadedFile::fake()->create('carta.docx', 10, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            // Archivo real (no fake): el servidor detecta el tipo por el contenido, como en producción.
            'HTML disfrazado de .pdf' => $this->archivoReal('falso.pdf', '<html><body><script>alert(1)</script></body></html>'),
            'PHP disfrazado de .jpg' => $this->archivoReal('foto.jpg', '<?php echo "hola"; ?>'),
            'PDF de 6 MB' => UploadedFile::fake()->create('grande.pdf', 6 * 1024, 'application/pdf'),
        ];
        $aceptados = [];
        foreach ($rechazos as $que => $archivo) {
            $login = 'rec_malo_'.substr(md5($que), 0, 6);
            $this->post('/maestros', $maestro($login, ['ine_documento' => $archivo]));
            $rechazado = session('errors')?->has('ine_documento') ?? false;
            $this->anotar('archivos.jsonl', ['caso' => $que, 'rechazado' => $rechazado, 'errores' => session('errors')?->all() ?? []]);
            if (! $rechazado || DB::table('usuario')->where('correo_electronico', "rec.{$login}@ejemplo.com")->exists()) {
                $aceptados[] = $que;
            }
        }
        $this->assertSame([], $aceptados, 'Archivos no permitidos que el sistema aceptó');

        // Foto: solo imágenes.
        $this->post('/maestros', $maestro('rec_foto_mala', ['foto' => self::pdfDePrueba('foto.pdf')]))->assertSessionHasErrors('foto');

        // Válidos: PDF, JPG y PNG de menos de 5 MB.
        $this->post('/maestros', $maestro('rec_archivo_bueno', [
            'ine_documento' => self::pdfDePrueba('ine.pdf'),
            'comprobante_domicilio' => UploadedFile::fake()->image('domicilio.jpg', 30, 30),
            'hoja_trayectoria' => UploadedFile::fake()->image('trayectoria.png', 30, 30),
        ]))->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('maestro')->join('usuario', 'usuario.id_usuario', '=', 'maestro.id_maestro')->where('correo_electronico', 'rec.rec_archivo_bueno@ejemplo.com')->value('hoja_trayectoria'));

        // Logotipo de la casa de más de 5 MB.
        $this->comoWeb('general');
        $this->post('/casas-cultura', ['nombre' => 'Casa logo grande', 'logotipo' => UploadedFile::fake()->image('logo.png')->size(6 * 1024)])->assertSessionHasErrors('logotipo');

        // Los documentos no se sirven desde public/.
        $ruta = DB::table('maestro')->where('id_maestro', static::$e['maestro_a1'])->value('ine_documento');
        $this->assertFileDoesNotExist(public_path($ruta));
        $this->assertFileDoesNotExist(public_path('storage/'.$ruta));
    }

    /** Archivo subido de verdad (en disco), cuyo tipo se detecta por el contenido. */
    private function archivoReal(string $nombre, string $contenido): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'rec');
        file_put_contents($ruta, $contenido);

        return new UploadedFile($ruta, $nombre, null, null, true);
    }

    public function test_contrasenas_guardadas_cifradas_y_no_expuestas(): void
    {
        $usuarios = DB::table('usuario')->get(['id_usuario', 'usuario_login', 'rol', 'contrasena']);
        $this->assertCount(15, $usuarios); // 3 administradores, 2 directores, 4 maestros y 6 alumnos
        foreach ($usuarios as $u) {
            // Maestros y alumnos son solo registros: sin usuario ni contraseña.
            if (in_array($u->rol, ['MAESTRO', 'ALUMNO'], true)) {
                $this->assertNull($u->usuario_login, "{$u->rol} {$u->id_usuario} con usuario de acceso");
                $this->assertNull($u->contrasena, "{$u->rol} {$u->id_usuario} con contraseña");

                continue;
            }
            $this->assertNotSame(self::CONTRASENA, $u->contrasena, "{$u->usuario_login} en texto plano");
            $this->assertTrue(Hash::isHashed($u->contrasena) || str_starts_with($u->contrasena, '$2y$'), "{$u->usuario_login} sin cifrar");
            $this->assertTrue(Hash::check(self::CONTRASENA, $u->contrasena), "{$u->usuario_login}: la contraseña cifrada no corresponde");
        }

        // La API no devuelve la contraseña.
        $this->comoApi('general');
        foreach (['/api/me', '/api/maestros/'.static::$e['maestro_a1'], '/api/directores', '/api/administradores', '/api/alumnos/'.static::$e['alumno_a1']] as $url) {
            $json = $this->getJson($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('"contrasena"', $json, $url);
            $this->assertStringNotContainsString('$2y$', $json, $url);
        }
    }
}
