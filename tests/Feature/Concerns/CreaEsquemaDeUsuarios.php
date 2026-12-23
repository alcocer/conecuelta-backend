<?php

namespace Tests\Feature\Concerns;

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

    protected function crearUsuario(string $login, string $contrasena, string $rol = 'ADMINISTRADOR'): Usuario
    {
        $usuario = new Usuario;
        $usuario->forceFill([
            'nombre' => 'Prueba',
            'apellido_paterno' => ucfirst($login),
            'usuario_login' => $login,
            'contrasena' => $contrasena,
            'rol' => $rol,
            'estado' => 'ACTIVO',
        ])->save();

        return $usuario;
    }
}
