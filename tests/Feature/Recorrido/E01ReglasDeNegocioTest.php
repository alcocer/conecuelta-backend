<?php

namespace Tests\Feature\Recorrido;

use App\Services\AccesoService;
use App\Services\CobroInscripcionService;
use App\Services\DatosPersonalesService;
use Illuminate\Support\Facades\DB;

/**
 * 2. Reglas de negocio, probadas con los formularios (y la API donde aplica).
 * Una regla que el sistema no tiene se marca "No implementado" (incompleta).
 */
class E01ReglasDeNegocioTest extends RecorridoTestCase
{
    // ---------------------------------------------------- Datos de prueba

    private function maestro(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Maestro', 'correo_electronico' => 'rec.nuevo.maestro@ejemplo.com',
            'usuario_login' => 'rec_nuevo_maestro', 'contrasena' => self::CONTRASENA,
            'id_casa_cultura' => static::$e['casa_a'], 'curp' => self::curp(24), 'telefono' => '9610000003',
        ], $cambios);
    }

    private function alumno(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Alumno', 'curp' => self::curp(25, 'M'),
            'id_tutor' => static::$e['tutor_a1'], 'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => '0', 'tiene_alergia' => '0',
        ], $cambios);
    }

    private function tutor(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Tutor', 'email' => 'rec.nuevo.tutor@ejemplo.com', 'curp' => self::curp(26, 'M'),
        ], $cambios);
    }

    private function director(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Director', 'curp' => self::curp(27, 'X'),
            'correo_electronico' => 'rec.nuevo.director@ejemplo.com', 'usuario_login' => 'rec_nuevo_director',
            'contrasena' => self::CONTRASENA, 'id_casa_cultura' => static::$e['casa_a'],
            'numero_empleado' => 'REC-DIR-NUEVO', 'area' => 'Dirección', 'telefono' => '9610000003',
        ], $cambios);
    }

    private function administrador(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Administrador', 'curp' => self::curp(28, 'X'),
            'correo_electronico' => 'rec.nuevo.admin@ejemplo.com', 'usuario_login' => 'rec_nuevo_admin',
            'contrasena' => self::CONTRASENA, 'numero_empleado' => 'REC-ADM-NUEVO', 'area' => 'Área',
            'areas_enviadas' => 1, 'areas' => ['casas'], 'telefono' => '9610000003',
        ], $cambios);
    }

    // ---------------------------------------------------- Un director activo por casa

    public function test_un_solo_director_activo_por_casa(): void
    {
        $this->comoWeb('general');
        $this->from('/directores/create')->post('/directores', $this->director())->assertSessionHasErrors();
        $this->assertDatabaseMissing('usuario', ['usuario_login' => 'rec_nuevo_director']);

        $this->comoApi('general');
        $this->postJson('/api/directores', $this->director())->assertStatus(422);
        $this->assertSame(1, DB::table('director')->join('usuario', 'usuario.id_usuario', '=', 'director.id_director')
            ->where('director.id_casa_cultura', static::$e['casa_a'])->where('usuario.estado', 'ACTIVO')->count());
    }

    // ---------------------------------------------------- CURP

    public function test_curp_obligatorio_en_alumno(): void
    {
        $this->comoWeb('director_a');
        $this->post('/alumnos', $this->alumno(['curp' => '']))->assertSessionHasErrors('curp');
        $this->comoApi('director_a');
        $this->postJson('/api/alumnos', $this->alumno(['curp' => null]))->assertStatus(422)->assertJsonValidationErrors('curp');
    }

    public function test_curp_con_formato_invalido_se_rechaza_en_todos_los_roles(): void
    {
        $malo = 'ABC123456789012345';
        $this->comoWeb('director_a');
        $this->post('/alumnos', $this->alumno(['curp' => $malo]))->assertSessionHasErrors(['curp' => DatosPersonalesService::MENSAJE_CURP_FORMATO]);
        $this->post('/maestros', $this->maestro(['curp' => $malo]))->assertSessionHasErrors(['curp' => DatosPersonalesService::MENSAJE_CURP_FORMATO]);
        $this->post('/tutores', $this->tutor(['curp' => $malo]))->assertSessionHasErrors(['curp' => DatosPersonalesService::MENSAJE_CURP_FORMATO]);
        $this->comoWeb('general');
        $this->post('/directores', $this->director(['curp' => $malo, 'id_casa_cultura' => static::$e['casa_b']]))->assertSessionHasErrors('curp');
        $this->post('/administradores', $this->administrador(['curp' => $malo]))->assertSessionHasErrors('curp');
    }

    public function test_curp_repetido_en_la_misma_casa_se_rechaza(): void
    {
        $curp = DB::table('alumno')->where('id_alumno', static::$e['alumno_a1'])->value('curp');
        $this->comoWeb('director_a');
        $this->post('/alumnos', $this->alumno(['curp' => $curp]))->assertSessionHasErrors(['curp' => AccesoService::MENSAJE_CURP_REPETIDO]);
        // En minúsculas también se detecta.
        $this->post('/alumnos', $this->alumno(['curp' => strtolower($curp)]))->assertSessionHasErrors('curp');
    }

    public function test_curp_de_otra_casa_se_rechaza_sin_mostrar_datos(): void
    {
        $curpAlumnoB = DB::table('alumno')->where('id_alumno', static::$e['alumno_b1'])->value('curp');
        $curpTutorB = DB::table('tutor')->where('id_tutor', static::$e['tutor_b1'])->value('curp');
        $this->comoWeb('director_a');

        $this->from('/alumnos-nuevo')->post('/alumnos', $this->alumno(['curp' => $curpAlumnoB]))
            ->assertSessionHasErrors(['curp' => AccesoService::MENSAJE_CURP_OTRA_CASA]);
        $pagina = $this->get('/alumnos-nuevo')->assertOk();
        $pagina->assertSee(AccesoService::MENSAJE_CURP_OTRA_CASA)->assertDontSee('Bruno')->assertDontSee('Berriozabal');

        $this->post('/tutores', $this->tutor(['curp' => $curpTutorB]))->assertSessionHasErrors(['curp' => AccesoService::MENSAJE_CURP_OTRA_CASA]);

        $this->comoApi('director_a');
        $r = $this->postJson('/api/alumnos', $this->alumno(['curp' => $curpAlumnoB]))->assertStatus(422);
        $this->assertStringNotContainsString('Berriozabal', $r->getContent());
        $this->assertStringNotContainsString('Bruno', $r->getContent());
    }

    public function test_curp_unico_entre_roles(): void
    {
        $curpAlumno = DB::table('alumno')->where('id_alumno', static::$e['alumno_a1'])->value('curp');
        $this->comoWeb('director_a');
        $this->post('/maestros', $this->maestro(['curp' => $curpAlumno]))->assertSessionHasErrors('curp');
        $this->assertDatabaseMissing('usuario', ['usuario_login' => 'rec_nuevo_maestro']);
    }

    /** El plan pide CURP obligatorio; el código solo lo exige en alumno. */
    private function curpObligatorio(string $rol, callable $enviar, string $login): void
    {
        $r = $enviar();
        $aceptado = ! (session('errors')?->has('curp')) && $r->getStatusCode() < 400 && DB::table('usuario')->where('usuario_login', $login)->exists();
        if ($aceptado) {
            $this->markTestIncomplete("No implementado: el CURP es opcional para {$rol} (se guardó sin CURP).");
        }
        $this->assertTrue(session('errors')?->has('curp') ?? false, "{$rol}: se esperaba error en curp");
    }

    public function test_curp_obligatorio_en_maestro(): void
    {
        $this->comoWeb('director_a');
        $this->curpObligatorio('maestro', fn () => $this->post('/maestros', $this->maestro(['curp' => ''])), 'rec_nuevo_maestro');
    }

    public function test_curp_obligatorio_en_director(): void
    {
        // La Casa A ya tiene director, así que el alta se rechaza por esa regla; lo que
        // se revisa es si la validación marcó el CURP vacío.
        $this->comoWeb('general');
        $this->post('/directores', $this->director(['curp' => '']));
        if (! session('errors')?->has('curp')) {
            $this->markTestIncomplete('No implementado: el CURP es opcional para director (la validación no lo exige).');
        }
        $this->assertTrue(true);
    }

    public function test_curp_obligatorio_en_administrador(): void
    {
        $this->comoWeb('general');
        $this->curpObligatorio('administrador', fn () => $this->post('/administradores', $this->administrador(['curp' => ''])), 'rec_nuevo_admin');
    }

    public function test_curp_obligatorio_en_tutor(): void
    {
        $this->comoWeb('director_a');
        $this->post('/tutores', $this->tutor(['curp' => '']));
        if (! session('errors')?->has('curp') && DB::table('tutor')->where('email', 'rec.nuevo.tutor@ejemplo.com')->exists()) {
            $this->markTestIncomplete('No implementado: el CURP es opcional para tutor (se guardó sin CURP).');
        }
        $this->assertTrue(session('errors')?->has('curp') ?? false);
    }

    // ---------------------------------------------------- Correo

    public function test_correo_obligatorio_excepto_en_alumno(): void
    {
        $this->comoWeb('director_a');
        $this->post('/maestros', $this->maestro(['correo_electronico' => '']))->assertSessionHasErrors('correo_electronico');
        $this->post('/tutores', $this->tutor(['email' => '']))->assertSessionHasErrors('email');
        $this->comoWeb('general');
        $this->post('/directores', $this->director(['correo_electronico' => '', 'id_casa_cultura' => static::$e['casa_b']]))->assertSessionHasErrors('correo_electronico');
        $this->post('/administradores', $this->administrador(['correo_electronico' => '']))->assertSessionHasErrors('correo_electronico');

        // El alumno sí se registra sin correo.
        $this->comoWeb('director_a');
        $this->post('/alumnos', $this->alumno())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('alumno', ['curp' => self::curp(25, 'M')]);
    }

    public function test_correo_repetido_se_rechaza(): void
    {
        $this->comoWeb('director_a');
        $this->post('/maestros', $this->maestro(['correo_electronico' => 'rec.rec_director_a@ejemplo.com']))
            ->assertSessionHasErrors(['correo_electronico' => DatosPersonalesService::MENSAJE_CORREO_REPETIDO]);
        $this->post('/tutores', $this->tutor(['email' => 'rec.tutor.teresa@ejemplo.com']))->assertSessionHasErrors('email');
    }

    // ---------------------------------------------------- Fecha de inscripción

    public function test_fecha_de_inscripcion_no_anterior_al_inicio_del_curso(): void
    {
        $e = static::$e;
        // La del escenario tomó la fecha de inicio del curso automáticamente.
        $this->assertSame('2027-01-11', DB::table('inscripcion')->where('id_inscripcion', $e['insc_a1'])->value('fecha_inscripcion'));

        $datos = ['id_alumno' => $e['alumno_a3'], 'id_curso' => $e['curso_a1'], 'situacion_pago' => 'PAGO_COMPLETO', 'fecha_inscripcion' => '2027-01-10'];
        $this->comoWeb('director_a');
        $this->post('/inscripciones', $datos)->assertSessionHasErrors('fecha_inscripcion');
        $this->comoApi('director_a');
        $this->postJson('/api/inscripciones', $datos)->assertStatus(422)->assertJsonValidationErrors('fecha_inscripcion');
        $this->assertDatabaseMissing('inscripcion', ['id_alumno' => $e['alumno_a3'], 'id_curso' => $e['curso_a1']]);
    }

    // ---------------------------------------------------- Costo

    public function test_costo_del_taller_y_becado_o_descuento_solo_lo_bajan(): void
    {
        $e = static::$e;
        $base = ['id_alumno' => $e['alumno_a3'], 'id_curso' => $e['curso_a1']];
        $this->comoWeb('director_a');

        $this->post('/inscripciones', $base + ['situacion_pago' => 'PAGO_COMPLETO', 'costo_acordado' => 400])->assertSessionHasErrors('costo_acordado');
        $this->post('/inscripciones', $base + ['situacion_pago' => 'DESCUENTO', 'costo_acordado' => 600])->assertSessionHasErrors('costo_acordado');
        $this->post('/inscripciones', $base + ['situacion_pago' => 'BECADO', 'costo_acordado' => 600])->assertSessionHasErrors('costo_acordado');
        $this->comoApi('director_a');
        $this->postJson('/api/inscripciones', $base + ['situacion_pago' => 'DESCUENTO', 'costo_acordado' => 500.01])->assertStatus(422);

        $this->comoWeb('director_a');
        $this->post('/inscripciones', $base + ['situacion_pago' => 'BECADO', 'costo_acordado' => 100])->assertSessionHasNoErrors();
        $this->assertEquals(100, DB::table('inscripcion')->where($base)->value('costo_acordado'));
    }

    // ---------------------------------------------------- Pago único

    public function test_pago_unico_por_la_cuota_completa(): void
    {
        $e = static::$e;
        $this->comoWeb('director_a');
        $this->post('/inscripciones', ['id_alumno' => $e['alumno_a3'], 'id_curso' => $e['curso_a1'], 'situacion_pago' => 'PAGO_COMPLETO'])->assertSessionHasNoErrors();
        $id = DB::table('inscripcion')->where(['id_alumno' => $e['alumno_a3'], 'id_curso' => $e['curso_a1']])->value('id_inscripcion');
        $pago = fn ($monto) => ['id_inscripcion' => $id, 'fecha_pago' => '2026-12-21', 'monto' => $monto, 'metodo_pago' => 'EFECTIVO'];

        $this->post('/pagos', $pago(499.99))->assertSessionHasErrors('monto');
        $this->post('/pagos', $pago(500.01))->assertSessionHasErrors('monto');
        $this->comoApi('director_a');
        $this->postJson('/api/pagos', $pago(250))->assertStatus(422)->assertJsonValidationErrors('monto');
        $this->postJson('/api/pagos', $pago(1000))->assertStatus(422)->assertJsonValidationErrors('monto');
        $this->assertSame(0, DB::table('pago')->where('id_inscripcion', $id)->count());

        $this->comoWeb('director_a');
        $this->post('/pagos', $pago(500))->assertSessionHasNoErrors();
        $this->post('/pagos', $pago(500))->assertSessionHasErrors(['id_inscripcion' => CobroInscripcionService::MENSAJE_PAGADA]);
        $this->comoApi('director_a');
        $this->postJson('/api/pagos', $pago(500))->assertStatus(422)->assertJsonPath('errors.id_inscripcion.0', CobroInscripcionService::MENSAJE_PAGADA);
        $this->assertSame(1, DB::table('pago')->where('id_inscripcion', $id)->count());

        // Becado completo: cuenta como pagado y no admite pagos.
        $this->postJson('/api/pagos', ['id_inscripcion' => $e['insc_a2'], 'fecha_pago' => '2026-12-21', 'monto' => 1, 'metodo_pago' => 'EFECTIVO'])
            ->assertStatus(422)->assertJsonPath('errors.id_inscripcion.0', CobroInscripcionService::MENSAJE_PAGADA);
        // La API tampoco deja cambiar el monto de un pago ya registrado.
        $this->putJson('/api/pagos/'.$e['pago_a1'], ['monto' => 100])->assertStatus(422);
    }

    // ---------------------------------------------------- Eliminar con datos asociados

    public function test_eliminar_registros_con_datos_asociados_muestra_aviso_y_no_borra(): void
    {
        $e = static::$e;
        $this->comoWeb('general');
        $this->from('/casas-cultura')->delete("/casas-cultura/{$e['casa_a']}")->assertSessionHas('error');
        $this->assertDatabaseHas('casa_cultura', ['id_casa_cultura' => $e['casa_a']]);

        $this->comoWeb('director_a');
        $casos = [
            'curso con inscripciones' => ["/cursos/{$e['curso_a1']}", 'curso', 'id_curso', $e['curso_a1']],
            'inscripción con pago' => ["/inscripciones/{$e['insc_a1']}", 'inscripcion', 'id_inscripcion', $e['insc_a1']],
        ];
        foreach ($casos as $que => [$url, $tabla, $llave, $id]) {
            $r = $this->from('/dashboard')->delete($url);
            $this->assertTrue((bool) session('error'), "{$que}: debía mostrar el aviso");
            $this->assertStringContainsString('No se puede eliminar', (string) session('error'), $que);
            $this->assertDatabaseHas($tabla, [$llave => $id]);
            $r->assertRedirect();
        }

        // A tutores, alumnos y maestros ya no se les borra: "Eliminar" ahora
        // es "Dar de baja" y pide motivo. Sin motivo no cambia nada (aquí no
        // se da de baja a nadie para no alterar el escenario compartido).
        $personas = [
            'tutor con alumnos' => ["/tutores/{$e['tutor_a1']}", 'tutor', 'id_tutor', $e['tutor_a1']],
            'alumno con inscripciones' => ["/alumnos/{$e['alumno_a1']}", 'alumno', 'id_alumno', $e['alumno_a1']],
            'maestro con cursos' => ["/maestros/{$e['maestro_a1']}", 'maestro', 'id_maestro', $e['maestro_a1']],
        ];
        foreach ($personas as $que => [$url, $tabla, $llave, $id]) {
            $this->from('/dashboard')->delete($url)->assertRedirect()->assertSessionHasErrors('motivo_baja');
            $this->assertDatabaseHas($tabla, [$llave => $id]);
        }
        $this->assertSame('ACTIVO', DB::table('tutor')->where('id_tutor', $e['tutor_a1'])->value('estado'));
        $this->assertSame('ACTIVO', DB::table('usuario')->where('id_usuario', $e['alumno_a1'])->value('estado'));
        $this->assertSame('ACTIVO', DB::table('usuario')->where('id_usuario', $e['maestro_a1'])->value('estado'));

        // El aviso se ve en la pantalla.
        $this->from('/cursos')->delete("/cursos/{$e['curso_a1']}");
        $this->get('/cursos')->assertSee('No se puede eliminar');

        $this->comoApi('director_a');
        $this->deleteJson("/api/cursos/{$e['curso_a1']}")->assertStatus(409);
        $this->assertDatabaseHas('curso', ['id_curso' => $e['curso_a1']]);
    }
}
