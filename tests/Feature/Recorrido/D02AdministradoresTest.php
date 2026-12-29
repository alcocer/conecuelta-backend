<?php

namespace Tests\Feature\Recorrido;

use App\Services\AdministradorActivoService;
use Illuminate\Support\Facades\DB;

/**
 * 2. Administradores: solo el general crea, edita o desactiva
 * administradores; un administrador limitado solo usa sus áreas.
 */
class D02AdministradoresTest extends RecorridoTestCase
{
    private function nuevoAdministrador(string $login): array
    {
        return [
            'nombre' => 'Nuevo', 'apellido_paterno' => 'Administrador', 'curp' => self::curp(26, 'X'),
            'correo_electronico' => "rec.{$login}@ejemplo.com", 'usuario_login' => $login,
            'contrasena' => self::CONTRASENA, 'numero_empleado' => 'REC-ADM-'.strtoupper($login),
            'area' => 'Área de prueba', 'areas_enviadas' => 1, 'areas' => ['casas'], 'telefono' => '9610000003',
        ];
    }

    public function test_el_general_crea_edita_y_desactiva_administradores(): void
    {
        $e = static::$e;
        $this->comoWeb('general');

        $this->get('/administradores')->assertOk()->assertSee('rec_admin_casas');
        $this->post('/administradores', $this->nuevoAdministrador('rec_admin_nuevo'))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('usuario', ['usuario_login' => 'rec_admin_nuevo', 'rol' => 'ADMINISTRADOR']);

        // Editar las áreas de un administrador limitado.
        $this->put("/administradores/{$e['admin_casas']}", [
            'usuario_login' => 'rec_admin_casas', 'telefono' => '9610000003', 'areas_enviadas' => 1, 'areas' => ['casas', 'estadisticas', 'cursos'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['casas', 'cursos', 'estadisticas'], DB::table('administrador_permiso')->where('id_administrador', $e['admin_casas'])->orderBy('area')->pluck('area')->all());

        // Desactivarlo: ya no puede entrar.
        $this->put("/administradores/{$e['admin_casas']}", ['usuario_login' => 'rec_admin_casas', 'telefono' => '9610000003', 'estado' => 'INACTIVO', 'motivo_baja' => 'Recorrido de pruebas'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('INACTIVO', DB::table('usuario')->where('id_usuario', $e['admin_casas'])->value('estado'));
        $this->app['auth']->forgetGuards();
        $this->post('/logout');
        $this->post('/login', ['login' => 'rec_admin_casas', 'contrasena' => self::CONTRASENA])->assertSessionHasErrors('login');
        $this->assertGuest();
    }

    public function test_el_general_no_se_puede_desactivar_ni_eliminar(): void
    {
        $e = static::$e;
        $this->comoWeb('general');

        $this->put("/administradores/{$e['admin_general']}", ['usuario_login' => 'rec_admin_general', 'telefono' => '9610000003', 'estado' => 'INACTIVO']);
        $this->assertSame('ACTIVO', DB::table('usuario')->where('id_usuario', $e['admin_general'])->value('estado'));

        $this->delete("/administradores/{$e['admin_general']}");
        $this->assertDatabaseHas('usuario', ['id_usuario' => $e['admin_general']]);
        $this->assertNotEmpty(AdministradorActivoService::MENSAJE_GENERAL);
    }

    public function test_un_administrador_limitado_no_gestiona_administradores(): void
    {
        $e = static::$e;
        foreach (['admin_sin_pagos', 'admin_casas', 'director_a'] as $perfil) {
            $this->comoWeb($perfil);
            $this->assertBloqueado($this->get('/administradores/create'), "{$perfil}: formulario de alta");
            $this->assertBloqueado($this->post('/administradores', $this->nuevoAdministrador("rec_intruso_{$perfil}")), "{$perfil}: crear");
            $this->assertBloqueado($this->put("/administradores/{$e['admin_casas']}", ['usuario_login' => 'rec_admin_casas', 'estado' => 'INACTIVO']), "{$perfil}: desactivar");
            $this->assertBloqueado($this->delete("/administradores/{$e['admin_casas']}"), "{$perfil}: eliminar");
            $this->assertBloqueado($this->post("/administradores/{$e['admin_casas']}/restablecer-contrasena", ['contrasena' => 'Otra-Clave-2026', 'contrasena_confirmation' => 'Otra-Clave-2026']), "{$perfil}: restablecer contraseña");

            $this->comoApi($perfil);
            $this->assertBloqueado($this->postJson('/api/administradores', $this->nuevoAdministrador("rec_intruso_api_{$perfil}")), "{$perfil}: API crear");
            $this->assertBloqueado($this->putJson("/api/administradores/{$e['admin_casas']}", ['estado' => 'INACTIVO']), "{$perfil}: API desactivar");
            $this->assertBloqueado($this->deleteJson("/api/administradores/{$e['admin_casas']}"), "{$perfil}: API eliminar");
        }

        $this->assertDatabaseMissing('usuario', ['usuario_login' => 'rec_intruso_admin_sin_pagos']);
        $this->assertSame('ACTIVO', DB::table('usuario')->where('id_usuario', $e['admin_casas'])->value('estado'));
    }

    public function test_el_administrador_de_casas_y_estadisticas_solo_usa_esas_areas(): void
    {
        $this->comoWeb('admin_casas');

        // Sus áreas: sí.
        $this->post('/casas-cultura', ['nombre' => 'Casa de Cultura Nueva Prueba', 'codigo_postal' => '29200'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('casa_cultura', ['nombre' => 'Casa de Cultura Nueva Prueba']);
        $this->get('/estadisticas')->assertOk();

        // El menú solo muestra sus áreas.
        $menu = $this->get('/dashboard')->assertOk();
        $menu->assertSee('href="'.route('casas.index').'"', false)->assertSee('href="'.route('estadisticas.index').'"', false);
        foreach (['alumnos.index', 'directores.index', 'pagos.index', 'administradores.index', 'modificaciones.index', 'cursos.index'] as $ruta) {
            $menu->assertDontSee('href="'.route($ruta).'"', false);
        }

        // Fuera de sus áreas: no.
        $this->assertBloqueado($this->post('/directores', []), 'crear director');
        $this->comoApi('admin_casas');
        $this->assertBloqueado($this->getJson('/api/alumnos'), 'API alumnos');
        $this->getJson('/api/estadisticas/generales')->assertOk();
    }

    public function test_el_administrador_sin_pagos_consulta_todo_menos_pagos(): void
    {
        $e = static::$e;
        $this->comoWeb('admin_sin_pagos');

        $menu = $this->get('/dashboard')->assertOk();
        $menu->assertSee('href="'.route('inscripciones.index').'"', false)->assertSee('href="'.route('alumnos.index').'"', false);
        $menu->assertDontSee('href="'.route('pagos.index').'"', false)->assertDontSee('href="'.route('administradores.index').'"', false);

        $this->assertBloqueado($this->get('/pagos'), 'listado de pagos');
        $this->get("/inscripciones/{$e['insc_a1']}/comprobante")->assertOk();

        // Solo consulta en las secciones del director.
        $this->assertBloqueado($this->post('/cursos', ['nombre_curso' => 'Intento', 'id_casa_cultura' => $e['casa_a'], 'id_maestro' => $e['maestro_a1'], 'periodo' => 'ENERO-JULIO']), 'crear curso');
        $this->assertBloqueado($this->post('/inscripciones', ['id_alumno' => $e['alumno_a3'], 'id_curso' => $e['curso_a1'], 'situacion_pago' => 'PAGO_COMPLETO']), 'inscribir');
        $this->assertBloqueado($this->delete("/alumnos/{$e['alumno_a3']}"), 'eliminar alumno');

        $this->comoApi('admin_sin_pagos');
        $this->assertBloqueado($this->getJson('/api/pagos'), 'API pagos');
        $this->assertBloqueado($this->getJson("/api/pagos/{$e['pago_a1']}"), 'API pago por id');
        $this->getJson('/api/inscripciones')->assertOk();
    }

    public function test_el_general_ve_administradores_en_el_menu(): void
    {
        $this->comoWeb('general');
        $this->get('/dashboard')->assertOk()->assertSee('href="'.route('administradores.index').'"', false);
    }
}
