<?php

namespace Tests\Feature\Recorrido;

use App\Http\Middleware\VerificarUsuarioActivo;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 2. Maestros y alumnos son solo registros: no inician sesión (web ni API),
 * aunque un dato viejo conserve contraseña, y una sesión o un token que les
 * haya quedado se rechaza con 403. La asistencia la captura el director de la
 * casa (solo en sus cursos) o un administrador con el área Asistencia.
 */
class D01MaestroTest extends RecorridoTestCase
{
    public function test_maestro_y_alumno_no_inician_sesion_aunque_tengan_contrasena_vieja(): void
    {
        $e = static::$e;
        foreach (['rec_maestro_viejo' => $e['maestro_a1'], 'rec_alumno_viejo' => $e['alumno_a1']] as $login => $id) {
            DB::table('usuario')->where('id_usuario', $id)->update(['usuario_login' => $login, 'contrasena' => Hash::make(self::CONTRASENA)]);

            $this->comoWeb('visitante');
            $this->from('/login')->post('/login', ['login' => $login, 'contrasena' => self::CONTRASENA])
                ->assertRedirect('/login')->assertSessionHasErrors('login');
            $this->assertStringStartsWith('Usuario o contraseña incorrectos.', session('errors')->first('login'));
            $this->assertGuest();

            $this->postJson('/api/login', ['login' => $login, 'contrasena' => self::CONTRASENA])
                ->assertStatus(401)->assertJsonMissingPath('token');
        }
    }

    public function test_una_sesion_o_un_token_viejo_del_maestro_se_rechaza(): void
    {
        $e = static::$e;
        $maestro = Usuario::findOrFail($e['maestro_a1']);

        $this->comoWeb('maestro_a');
        $this->get('/dashboard')->assertForbidden()->assertSee(VerificarUsuarioActivo::MENSAJE_SIN_ACCESO);
        $this->assertGuest('web');

        $this->app['auth']->forgetGuards();
        $token = $maestro->createToken('token-viejo')->plainTextToken;
        $this->withToken($token)->getJson('/api/cursos')
            ->assertForbidden()->assertJson(['message' => VerificarUsuarioActivo::MENSAJE_SIN_ACCESO]);
        $this->assertSame(0, $maestro->tokens()->count(), 'el token del maestro debe borrarse');
    }

    public function test_el_director_captura_la_asistencia_solo_de_su_casa(): void
    {
        $e = static::$e;
        $this->comoWeb('director_a');

        $this->get("/asistencia/tomar?id_curso={$e['curso_a1']}")->assertOk()->assertSee('Alma');
        $this->post('/asistencia', [
            'id_curso' => $e['curso_a1'], 'fecha_clase' => '2027-01-18',
            'inscripciones' => [$e['insc_a1'], $e['insc_a2']], 'presentes' => [$e['insc_a2']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('asistencia')->where('fecha_clase', '2027-01-18')->whereIn('id_inscripcion', [$e['insc_a1'], $e['insc_a2']])->count());

        // Lo de la otra casa, no.
        $antes = DB::table('asistencia')->count();
        $this->assertBloqueado($this->get("/asistencia/tomar?id_curso={$e['curso_b1']}"), 'tomar asistencia de un curso de la otra casa');
        $this->assertBloqueado($this->post('/asistencia', [
            'id_curso' => $e['curso_b1'], 'fecha_clase' => '2027-02-08',
            'inscripciones' => [$e['insc_b1']], 'presentes' => [$e['insc_b1']],
        ]), 'guardar asistencia en un curso de la otra casa');
        $this->assertBloqueado($this->post('/asistencia', [
            'id_curso' => $e['curso_a1'], 'fecha_clase' => '2027-02-08',
            'inscripciones' => [$e['insc_a1'], $e['insc_b1']], 'presentes' => [],
        ]), 'colar una inscripción de la otra casa en su lista');

        $this->comoApi('director_a');
        $this->assertBloqueado($this->postJson('/api/asistencias', ['id_inscripcion' => $e['insc_b1'], 'fecha_clase' => '2027-02-09', 'presente' => true]), 'API asistencia de la otra casa');
        $this->postJson('/api/asistencias', ['id_inscripcion' => $e['insc_a1'], 'fecha_clase' => '2027-02-09', 'presente' => true])->assertSuccessful();
        $this->assertSame($antes + 1, DB::table('asistencia')->count());
    }

    public function test_el_administrador_con_el_area_asistencia_tambien_la_captura(): void
    {
        $e = static::$e;

        $this->comoWeb('admin_sin_pagos');
        $this->get("/asistencia/tomar?id_curso={$e['curso_b1']}")->assertOk()->assertSee('Berriozabal');
        $this->post('/asistencia', [
            'id_curso' => $e['curso_b1'], 'fecha_clase' => '2027-01-25',
            'inscripciones' => [$e['insc_b1']], 'presentes' => [$e['insc_b1']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue((bool) DB::table('asistencia')->where(['id_inscripcion' => $e['insc_b1'], 'fecha_clase' => '2027-01-25'])->value('presente'));

        // Sin el área, no.
        $this->comoWeb('admin_casas');
        $this->assertBloqueado($this->get("/asistencia/tomar?id_curso={$e['curso_b1']}"), 'tomar asistencia sin el área');
    }
}
