<?php

namespace Tests\Feature\Concerns;

use App\Models\Administrador;
use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Curso;
use App\Models\Director;
use App\Models\Inscripcion;
use App\Models\Maestro;
use App\Models\Pago;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\PermisoAreaService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El esquema real vive en database/sql/ (no en migraciones), así que las
 * pruebas de login crean en SQLite solo las tablas que necesitan: usuario y
 * administrador (para el perfil que devuelve la API). La tabla
 * personal_access_tokens sí sale de la migración de Sanctum (RefreshDatabase),
 * y el catálogo municipio de la migración 2026_12_26_000006.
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
            foreach (['calle', 'numero', 'colonia', 'municipio', 'cp'] as $columna) {
                $table->string($columna)->nullable();
            }
            $table->char('cve_mun', 3)->nullable();
            $table->string('referencia')->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('correo_electronico', 150)->nullable()->unique();
            $table->string('usuario_login', 50)->nullable()->unique();
            $table->string('contrasena')->nullable();
            $table->string('rol');
            $table->string('foto')->nullable();
            $table->string('estado')->default('ACTIVO');
            $table->dateTime('fecha_baja')->nullable();
            $table->string('motivo_baja', 500)->nullable();
            $table->dateTime('fecha_registro')->useCurrent();
        });

        Schema::create('administrador', function (Blueprint $table) {
            $table->unsignedInteger('id_administrador')->primary();
            $table->string('nombre', 100);
            $table->string('apellido_paterno', 100);
            $table->string('apellido_materno', 100)->default('SIN APELLIDO');
            $table->string('nivel_acceso', 50)->nullable();
            $table->date('fecha_asignacion')->nullable();
            $table->string('numero_empleado', 30)->nullable()->unique();
            $table->string('area', 150)->nullable();
            $table->boolean('es_general')->default(false);
        });

        Schema::create('administrador_permiso', function (Blueprint $table) {
            $table->unsignedInteger('id_administrador');
            $table->string('area', 50);
            $table->primary(['id_administrador', 'area']);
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
            $table->char('cve_mun', 3)->nullable();
            $table->string('localidad', 100)->nullable();
            $table->string('direccion')->nullable();
            foreach (['calle', 'numero', 'colonia', 'referencia'] as $columna) {
                $table->string($columna)->nullable();
            }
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
            $table->string('numero_empleado', 30)->nullable()->unique();
            $table->string('area', 150)->nullable();
        });

        Schema::create('modificacion', function (Blueprint $table) {
            $table->increments('id_modificacion');
            $table->unsignedInteger('id_usuario')->nullable();
            $table->string('nombre_usuario')->nullable();
            $table->string('accion');
            $table->string('entidad', 100);
            $table->unsignedInteger('id_registro')->nullable();
            $table->string('descripcion', 1000);
            $table->dateTime('fecha_hora')->useCurrent();
        });
    }

    /**
     * Tablas del lado académico (maestros, tutores, alumnos, cursos,
     * inscripciones, pagos, asistencias y constancias), para las pruebas de
     * aislamiento entre casas. Requiere crearEsquemaDeCasasYDirectores().
     */
    protected function crearEsquemaAcademico(): void
    {
        Schema::create('maestro', function (Blueprint $table) {
            $table->unsignedInteger('id_maestro')->primary();
            $table->string('nombre', 100);
            $table->string('apellido_paterno', 100);
            $table->string('apellido_materno', 100)->default('SIN APELLIDO');
            $table->unsignedInteger('id_casa_cultura');
            foreach (['numero_empleado', 'numero_contrato', 'especialidad_artistica', 'formacion_academica', 'tipo_contrato',
                'fecha_contratacion', 'horas_asignadas', 'curp', 'foto', 'ine_numero', 'ine_documento', 'comprobante_domicilio',
                'hoja_trayectoria', 'semblanza', 'carta_compromiso_1', 'carta_compromiso_2'] as $columna) {
                $table->string($columna)->nullable();
            }
        });

        Schema::create('tutor', function (Blueprint $table) {
            $table->increments('id_tutor');
            $table->string('nombre', 100);
            $table->string('apellido_paterno', 100);
            $table->string('apellido_materno', 100)->default('SIN APELLIDO');
            foreach (['sexo', 'calle', 'colonia', 'numero', 'cp', 'municipio', 'referencia', 'telefono1', 'email', 'foto'] as $columna) {
                $table->string($columna)->nullable();
            }
            $table->char('cve_mun', 3)->nullable();
            $table->string('curp', 18)->nullable()->unique();
            $table->unsignedInteger('id_casa_cultura')->nullable();
            $table->string('estado', 10)->default('ACTIVO');
            $table->dateTime('fecha_baja')->nullable();
            $table->string('motivo_baja', 500)->nullable();
            $table->dateTime('fecha_registro')->useCurrent();
        });

        Schema::create('alumno', function (Blueprint $table) {
            $table->unsignedInteger('id_alumno')->primary();
            $table->string('nombre', 100);
            $table->string('apellido_paterno', 100);
            $table->string('apellido_materno', 100)->default('SIN APELLIDO');
            $table->string('curp', 18)->unique();
            foreach (['escolaridad', 'ocupacion', 'telefono_1', 'telefono_2', 'descripcion_enfermedad_alergia',
                'nombre_padre_madre_tutor', 'parentesco_tutor', 'telefono_emergencia', 'foto', 'tipo_tutor'] as $columna) {
                $table->string($columna)->nullable();
            }
            $table->boolean('padece_enfermedad')->default(false);
            $table->boolean('tiene_enfermedad')->nullable();
            $table->string('enfermedades')->nullable();
            $table->boolean('tiene_alergia')->nullable();
            $table->string('alergias')->nullable();
            $table->string('grupo_indigena')->default('NINGUNO');
            $table->string('grupo_indigena_otro', 100)->nullable();
            $table->unsignedInteger('id_tutor');
            $table->unsignedInteger('id_casa_cultura')->nullable();
        });

        Schema::create('curso', function (Blueprint $table) {
            $table->increments('id_curso');
            $table->string('nombre_curso', 150);
            $table->string('disciplina_artistica')->nullable();
            $table->unsignedInteger('id_casa_cultura');
            $table->unsignedInteger('id_maestro');
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->string('dias_clase')->nullable();
            $table->time('hora_inicio')->nullable();
            $table->time('hora_fin')->nullable();
            $table->string('periodo')->default('ENERO-JULIO');
            $table->unsignedSmallInteger('cupo_maximo')->nullable();
            $table->decimal('costo_inscripcion', 10, 2)->default(0);
            $table->string('estado')->default('ACTIVO');
            $table->string('carta_compromiso')->nullable();
        });

        Schema::create('curso_dia', function (Blueprint $table) {
            $table->unsignedInteger('id_curso');
            $table->string('dia');
            $table->primary(['id_curso', 'dia']);
        });

        Schema::create('inscripcion', function (Blueprint $table) {
            $table->increments('id_inscripcion');
            $table->unsignedInteger('id_alumno');
            $table->unsignedInteger('id_curso');
            $table->string('numero_folio', 30)->unique();
            $table->date('fecha_inscripcion');
            $table->unsignedTinyInteger('edad_al_inscribirse')->nullable();
            $table->string('direccion_actual')->nullable();
            $table->decimal('monto_pagado', 10, 2)->default(0);
            $table->decimal('costo_acordado', 10, 2)->default(0);
            $table->string('estado')->default('ACTIVA');
            $table->date('fecha_retiro')->nullable();
            $table->string('situacion_pago')->default('PAGO_COMPLETO');
            $table->unique(['id_alumno', 'id_curso']);
        });

        Schema::create('pago', function (Blueprint $table) {
            $table->increments('id_pago');
            $table->unsignedInteger('id_inscripcion');
            $table->date('fecha_pago');
            $table->decimal('monto', 10, 2);
            $table->string('metodo_pago')->default('EFECTIVO');
            $table->string('numero_recibo', 30)->nullable()->unique();
            $table->unsignedInteger('id_usuario_recibio')->nullable();
            $table->string('nombre_recibio')->nullable();
        });

        Schema::create('asistencia', function (Blueprint $table) {
            $table->increments('id_asistencia');
            $table->unsignedInteger('id_inscripcion');
            $table->date('fecha_clase');
            $table->boolean('presente')->default(false);
            $table->unique(['id_inscripcion', 'fecha_clase']);
        });

        Schema::create('constancia', function (Blueprint $table) {
            $table->increments('id_constancia');
            $table->unsignedInteger('id_inscripcion')->unique();
            $table->date('fecha_emision');
            $table->string('codigo_verificacion', 50)->unique();
            $table->decimal('porcentaje_asistencia', 5, 2)->nullable();
            $table->unsignedInteger('firmado_por')->nullable();
            $table->string('nombre_firmante')->nullable();
        });
    }

    /**
     * Maestro de prueba: como en el sistema, sin usuario ni contraseña (no
     * inicia sesión). $login solo sirve para armar su nombre y su correo.
     */
    protected function crearMaestro(string $login, CasaCultura $casa): Maestro
    {
        $usuario = $this->crearUsuario($login, 'Correcta-2026', 'MAESTRO');
        $usuario->forceFill(['usuario_login' => null, 'contrasena' => null])->save();

        return Maestro::create(['id_maestro' => $usuario->id_usuario, 'id_casa_cultura' => $casa->id_casa_cultura]);
    }

    protected function crearTutor(string $nombre, ?CasaCultura $casa, ?string $curp = null): Tutor
    {
        return Tutor::create([
            'nombre' => $nombre,
            'apellido_paterno' => 'Prueba',
            'curp' => $curp,
            'id_casa_cultura' => $casa?->id_casa_cultura,
        ]);
    }

    protected function crearAlumno(string $nombre, ?CasaCultura $casa, Tutor $tutor, string $curp): Alumno
    {
        $usuario = new Usuario;
        $usuario->forceFill([
            'nombre' => $nombre,
            'apellido_paterno' => 'Prueba',
            // Los alumnos no tienen usuario ni contraseña: no inician sesión.
            'rol' => 'ALUMNO',
        ])->save();

        return Alumno::create([
            'id_alumno' => $usuario->id_usuario,
            'curp' => $curp,
            // Ya respondidas (No); las pruebas de "sin registrar" las ponen en null.
            'tiene_enfermedad' => false,
            'tiene_alergia' => false,
            'id_tutor' => $tutor->id_tutor,
            'id_casa_cultura' => $casa?->id_casa_cultura,
        ]);
    }

    protected function crearCurso(string $nombre, CasaCultura $casa, Maestro $maestro, float $costo = 500): Curso
    {
        return Curso::create([
            'nombre_curso' => $nombre,
            'id_casa_cultura' => $casa->id_casa_cultura,
            'id_maestro' => $maestro->id_maestro,
            'periodo' => 'ENERO-JULIO',
            'costo_inscripcion' => $costo,
            'estado' => 'ACTIVO',
        ]);
    }

    /**
     * Inscripción de prueba; el costo acordado es el del curso salvo que se indique otro.
     */
    protected function crearInscripcion(Alumno $alumno, Curso $curso, string $folio, string $situacion = 'PAGO_COMPLETO', ?float $costoAcordado = null): Inscripcion
    {
        return Inscripcion::create([
            'id_alumno' => $alumno->id_alumno,
            'id_curso' => $curso->id_curso,
            'numero_folio' => $folio,
            'fecha_inscripcion' => '2026-01-15',
            'situacion_pago' => $situacion,
            'costo_acordado' => $costoAcordado ?? $curso->costo_inscripcion,
        ]);
    }

    protected function crearPago(Inscripcion $inscripcion, float $monto, string $recibo): Pago
    {
        return Pago::create([
            'id_inscripcion' => $inscripcion->id_inscripcion,
            'fecha_pago' => '2026-01-15',
            'monto' => $monto,
            'numero_recibo' => $recibo,
        ]);
    }

    protected function crearUsuario(string $login, string $contrasena, string $rol = 'ADMINISTRADOR', string $estado = 'ACTIVO'): Usuario
    {
        $usuario = new Usuario;
        $usuario->forceFill([
            'nombre' => 'Prueba',
            'apellido_paterno' => ucfirst($login),
            'usuario_login' => $login,
            'correo_electronico' => $login.'@prueba.test',
            // El teléfono es obligatorio para administradores, directores y maestros.
            'telefono' => '9610000000',
            'contrasena' => $contrasena,
            'rol' => $rol,
            'estado' => $estado,
        ])->save();

        return $usuario;
    }

    /**
     * Administrador de prueba. Por defecto no es el general y tiene todas las
     * áreas (como los administradores que ya existían al migrar); $areas
     * permite darle solo algunas.
     */
    protected function crearAdministrador(string $login, string $estado = 'ACTIVO', bool $general = false, ?array $areas = null): Usuario
    {
        $usuario = $this->crearUsuario($login, 'Correcta-2026', 'ADMINISTRADOR', $estado);
        $administrador = Administrador::create([
            'id_administrador' => $usuario->id_usuario,
            'nivel_acceso' => 'TOTAL',
            'numero_empleado' => 'EMP-'.strtoupper($login),
            'area' => 'Área de prueba',
        ]);
        $administrador->forceFill(['es_general' => $general])->save();
        app(PermisoAreaService::class)->guardarAreas($usuario->id_usuario, $areas ?? array_keys(PermisoAreaService::AREAS));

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
            'numero_empleado' => 'EMP-'.strtoupper($login),
            'area' => 'Área de prueba',
        ]);
        $casa->update(['id_director' => $usuario->id_usuario]);

        return $director;
    }
}
