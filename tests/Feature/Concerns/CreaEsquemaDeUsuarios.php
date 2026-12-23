<?php

namespace Tests\Feature\Concerns;

use App\Models\Administrador;
use App\Models\CasaCultura;
use App\Models\Director;
use App\Models\Usuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El esquema real vive en database/sql/ (no en migraciones), así que las
 * pruebas de login crean en SQLite solo las tablas que necesitan: usuario y
 * administrador (para el perfil que devuelve la API). La tabla
 * personal_access_tokens sí sale de la migración de Sanctum (RefreshDatabase).
 */
trait CreaEsquemaDeUsuarios
{
    protected function crearEsquemaDeUsuarios(): void
    {
        Schema::create('usuario', function (Blueprint $table) {
            $table->increments('id_usuario');
            $table->string('nombre', 100);
            $table->string('apellido_paterno', 100);
            $table->string('apellido_materno', 100)->default('SIN APELLIDO');
            $table->string('documento_identidad', 20)->nullable()->unique();
            $table->date('fecha_nacimiento')->nullable();
            $table->string('genero')->nullable();
            $table->string('direccion')->nullable();
            $table->string('referencia')->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('correo_electronico', 150)->nullable()->unique();
            $table->string('usuario_login', 50)->unique();
            $table->string('contrasena');
            $table->string('rol');
            $table->string('foto')->nullable();
            $table->string('estado')->default('ACTIVO');
            $table->dateTime('fecha_registro')->useCurrent();
        });

        Schema::create('administrador', function (Blueprint $table) {
            $table->unsignedInteger('id_administrador')->primary();
            $table->string('nombre', 100);
            $table->string('apellido_paterno', 100);
            $table->string('apellido_materno', 100)->default('SIN APELLIDO');
            $table->string('nivel_acceso', 50)->nullable();
            $table->date('fecha_asignacion')->nullable();
        });
    }

    /**
     * Tablas extra para las reglas de directores y administradores: casas,
     * directores y la bitácora (modificacion) que escriben los controladores Web.
     */
    protected function crearEsquemaDeCasasYDirectores(): void
    {
        Schema::create('casa_cultura', function (Blueprint $table) {
            $table->increments('id_casa_cultura');
            $table->string('nombre', 150);
            $table->string('municipio', 100)->nullable();
            $table->string('localidad', 100)->nullable();
            $table->string('direccion')->nullable();
            $table->string('codigo_postal', 10)->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('redes_sociales')->nullable();
            $table->string('correo', 150)->nullable();
            $table->date('fecha_alta')->nullable();
            $table->string('logotipo')->nullable();
            $table->unsignedInteger('id_director')->nullable();
            $table->dateTime('fecha_registro')->useCurrent();
        });

        Schema::create('director', function (Blueprint $table) {
            $table->unsignedInteger('id_director')->primary();
            $table->string('nombre', 100);
            $table->string('apellido_paterno', 100);
            $table->string('apellido_materno', 100)->default('SIN APELLIDO');
            $table->unsignedInteger('id_casa_cultura');
            $table->date('fecha_inicio_cargo')->nullable();
            $table->date('fecha_fin_cargo')->nullable();
            $table->string('numero_nombramiento', 50)->nullable();
        });

        Schema::create('modificacion', function (Blueprint $table) {
            $table->increments('id_modificacion');
            $table->unsignedInteger('id_usuario');
            $table->string('accion');
            $table->string('entidad', 100);
            $table->string('descripcion');
            $table->dateTime('fecha_hora')->useCurrent();
        });
    }

    protected function crearUsuario(string $login, string $contrasena, string $rol = 'ADMINISTRADOR', string $estado = 'ACTIVO'): Usuario
    {
        $usuario = new Usuario;
        $usuario->forceFill([
            'nombre' => 'Prueba',
            'apellido_paterno' => ucfirst($login),
            'usuario_login' => $login,
            'contrasena' => $contrasena,
            'rol' => $rol,
            'estado' => $estado,
        ])->save();

        return $usuario;
    }

    protected function crearAdministrador(string $login, string $estado = 'ACTIVO'): Usuario
    {
        $usuario = $this->crearUsuario($login, 'Correcta-2026', 'ADMINISTRADOR', $estado);
        Administrador::create(['id_administrador' => $usuario->id_usuario, 'nivel_acceso' => 'TOTAL']);

        return $usuario;
    }

    protected function crearCasa(string $nombre): CasaCultura
    {
        return CasaCultura::create(['nombre' => $nombre]);
    }

    protected function crearDirector(string $login, CasaCultura $casa, string $estado = 'ACTIVO', ?string $fechaFinCargo = null, string $contrasena = 'Correcta-2026'): Director
    {
        $usuario = $this->crearUsuario($login, $contrasena, 'DIRECTOR', $estado);
        $director = Director::create([
            'id_director' => $usuario->id_usuario,
            'id_casa_cultura' => $casa->id_casa_cultura,
            'fecha_inicio_cargo' => '2026-01-01',
            'fecha_fin_cargo' => $fechaFinCargo,
        ]);
        $casa->update(['id_director' => $usuario->id_usuario]);

        return $director;
    }
}
