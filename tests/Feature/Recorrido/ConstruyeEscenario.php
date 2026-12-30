<?php

namespace Tests\Feature\Recorrido;

use App\Models\Administrador;
use App\Models\Alumno;
use App\Models\CasaCultura;
use App\Models\Constancia;
use App\Models\Curso;
use App\Models\Inscripcion;
use App\Models\Pago;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Services\PermisoAreaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Arma el escenario del recorrido usando el propio sistema (formularios web).
 * Solo el primer administrador (el general) se inserta directo en la base.
 *
 * Cada casa tiene un "apellido" distintivo que aparece en todo lo suyo
 * (personas, cursos y la propia casa): Arandas en la Casa A y Berriozabal
 * en la Casa B. Así las pruebas de aislamiento buscan ese texto en las
 * pantallas de la otra casa.
 *
 * Escenario:
 * - Administrador general + 2 administradores creados por él: uno solo con
 *   "Casas de cultura" y "Estadísticas", otro con todo menos "Pagos".
 * - Casa A y Casa B, un director en cada una.
 * - 2 maestros por casa con documentos (PDF y JPG generados aquí). Son solo
 *   registros: no tienen usuario ni contraseña (el segundo dato de cada
 *   maestro en CASAS solo arma su correo).
 * - 2 cursos por casa con fecha de inicio y costo distintos.
 * - 3 tutores y 3 alumnos por casa.
 * - Inscripciones (pago completo, becado y descuento), pagos, asistencia y
 *   un reconocimiento en cada casa.
 */
trait ConstruyeEscenario
{
    /** Datos fijos del escenario por casa. */
    public const CASAS = [
        'a' => [
            'token' => 'Arandas',
            'casa' => 'Casa de Cultura Arandas',
            'director' => ['Daniela', 'rec_director_a'],
            'maestros' => [['Mario', 'rec_maestro_a1'], ['Marta', 'rec_maestro_a2']],
            'cursos' => [
                ['Pintura Arandas', '2027-01-11', 500, 0],
                ['Danza Arandas', '2027-02-01', 300, 1],
            ],
            'tutores' => ['Teresa', 'Tomas', 'Tania'],
            // [nombre, índice de curso, situación, costo acordado, monto pagado o null]
            'alumnos' => [
                ['Alma', 0, 'PAGO_COMPLETO', null, 500],
                ['Andres', 0, 'BECADO', 0, null],
                ['Abril', 1, 'DESCUENTO', 200, 200],
            ],
            'curp' => 1,
        ],
        'b' => [
            'token' => 'Berriozabal',
            'casa' => 'Casa de Cultura Berriozabal',
            'director' => ['Diego', 'rec_director_b'],
            'maestros' => [['Manuel', 'rec_maestro_b1'], ['Mirna', 'rec_maestro_b2']],
            'cursos' => [
                ['Guitarra Berriozabal', '2027-01-18', 450, 0],
                ['Teatro Berriozabal', '2027-03-01', 250, 1],
            ],
            'tutores' => ['Tadeo', 'Tere', 'Tobias'],
            'alumnos' => [
                ['Bruno', 0, 'PAGO_COMPLETO', null, 450],
                ['Berta', 0, 'BECADO', 0, null],
                ['Blanca', 1, 'DESCUENTO', 150, 150],
            ],
            'curp' => 15,
        ],
    ];

    /** CURP inventado con formato oficial válido; $n de 1 a 28 da uno distinto. */
    public static function curp(int $n, string $sexo = 'H'): string
    {
        return 'RECA9001'.sprintf('%02d', $n).$sexo.'CSRRCA1';
    }

    /** PDF mínimo pero real, generado en la prueba. */
    public static function pdfDePrueba(string $nombre): UploadedFile
    {
        $contenido = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";

        return UploadedFile::fake()->createWithContent($nombre, $contenido);
    }

    protected function construirEscenario(): void
    {
        $this->vaciarBase();
        static::$e = [];

        // 1) Administrador general: lo único que se inserta directo.
        $general = new Usuario;
        $general->forceFill([
            'nombre' => 'Gabriela',
            'apellido_paterno' => 'General',
            'apellido_materno' => 'Prueba',
            'correo_electronico' => 'rec.admin.general@ejemplo.com',
            'telefono' => '9610000003',
            'usuario_login' => 'rec_admin_general',
            'contrasena' => self::CONTRASENA,
            'rol' => 'ADMINISTRADOR',
            'estado' => 'ACTIVO',
        ])->save();
        (new Administrador)->forceFill([
            'id_administrador' => $general->id_usuario,
            'nivel_acceso' => 'TOTAL',
            'fecha_asignacion' => now()->toDateString(),
            'numero_empleado' => 'REC-ADM-001',
            'area' => 'Dirección de Casas de Cultura',
            'es_general' => true,
        ])->save();
        static::$e['admin_general'] = $general->id_usuario;

        // 2) El general crea los otros dos administradores.
        $this->comoWeb('general');
        $todasMenosPagos = array_values(array_diff(array_keys(PermisoAreaService::AREAS), ['pagos']));
        foreach ([
            'admin_casas' => ['Carlos', 'rec_admin_casas', ['casas', 'estadisticas'], 2],
            'admin_sin_pagos' => ['Silvia', 'rec_admin_sin_pagos', $todasMenosPagos, 3],
        ] as $clave => [$nombre, $login, $areas, $n]) {
            $this->enviar('post', '/administradores', [
                'nombre' => $nombre, 'apellido_paterno' => 'Limitado', 'apellido_materno' => 'Prueba',
                'curp' => self::curp($n, 'X'), 'correo_electronico' => "rec.{$login}@ejemplo.com",
                'usuario_login' => $login, 'contrasena' => self::CONTRASENA,
                'numero_empleado' => 'REC-ADM-00'.$n, 'area' => 'Área de prueba', 'telefono' => '9610000003',
                'areas_enviadas' => 1, 'areas' => $areas,
            ]);
            static::$e[$clave] = Usuario::where('usuario_login', $login)->value('id_usuario');
        }

        // 3) Casas y directores (los crea el general).
        foreach (self::CASAS as $k => $c) {
            $this->comoWeb('general');
            $this->enviar('post', '/casas-cultura', [
                'nombre' => $c['casa'], 'localidad' => $c['token'],
                'calle' => 'Avenida Central', 'numero' => '10', 'colonia' => 'Centro',
                'cve_mun' => $k === 'a' ? '101' : '027', 'codigo_postal' => $k === 'a' ? '29000' : '29130',
                'telefono' => '9610000001', 'correo' => "casa.{$k}@ejemplo.com", 'fecha_alta' => '2026-01-01',
            ]);
            $idCasa = CasaCultura::where('nombre', $c['casa'])->value('id_casa_cultura');
            static::$e["casa_{$k}"] = $idCasa;

            [$nombre, $login] = $c['director'];
            $this->enviar('post', '/directores', [
                'nombre' => $nombre, 'apellido_paterno' => $c['token'], 'apellido_materno' => 'Prueba',
                'curp' => self::curp($c['curp'], 'M'), 'correo_electronico' => "rec.{$login}@ejemplo.com",
                'usuario_login' => $login, 'contrasena' => self::CONTRASENA,
                'id_casa_cultura' => $idCasa, 'fecha_inicio_cargo' => '2026-01-01',
                'numero_empleado' => 'REC-DIR-'.strtoupper($k), 'area' => 'Dirección de la casa', 'telefono' => '9610000003',
            ]);
            static::$e["director_{$k}"] = Usuario::where('usuario_login', $login)->value('id_usuario');
        }

        // 4) Cada director registra lo de su casa.
        foreach (self::CASAS as $k => $c) {
            $this->construirCasa($k, $c);
        }
    }

    private function construirCasa(string $k, array $c): void
    {
        $idCasa = static::$e["casa_{$k}"];
        $n = $c['curp'] + 1;
        $this->comoWeb("director_{$k}");

        // Maestros con documentos.
        foreach ($c['maestros'] as $i => [$nombre, $login]) {
            $this->comoWeb("director_{$k}");
            $this->enviar('post', '/maestros', [
                'nombre' => $nombre, 'apellido_paterno' => $c['token'], 'apellido_materno' => 'Prueba',
                'curp' => self::curp($n++), 'correo_electronico' => "rec.{$login}@ejemplo.com",
                'id_casa_cultura' => $idCasa, 'especialidad_artistica' => 'Artes', 'horas_asignadas' => 10, 'telefono' => '9610000003',
                'ine_documento' => self::pdfDePrueba("ine-{$login}.pdf"),
                'comprobante_domicilio' => UploadedFile::fake()->image("domicilio-{$login}.jpg", 40, 40),
            ]);
            static::$e['maestro_'.$k.($i + 1)] = Usuario::where('correo_electronico', "rec.{$login}@ejemplo.com")->value('id_usuario');
        }

        // Cursos con fecha de inicio y costo distintos.
        foreach ($c['cursos'] as $i => [$nombre, $inicio, $costo, $maestro]) {
            $this->enviar('post', '/cursos', [
                'nombre_curso' => $nombre, 'disciplina_artistica' => 'Artes '.$c['token'],
                'id_casa_cultura' => $idCasa, 'id_maestro' => static::$e['maestro_'.$k.($maestro + 1)],
                'fecha_inicio' => $inicio, 'fecha_fin' => '2027-06-30', 'dias' => [$i === 0 ? 'LUNES' : 'MIERCOLES'], 'hora_inicio' => '16:00', 'hora_fin' => '18:00',
                'periodo' => 'ENERO-JULIO', 'cupo_maximo' => 20, 'costo_inscripcion' => $costo, 'estado' => 'ACTIVO',
            ]);
            static::$e['curso_'.$k.($i + 1)] = Curso::where('nombre_curso', $nombre)->value('id_curso');
        }

        // Tutores y alumnos (uno por tutor).
        foreach ($c['tutores'] as $i => $nombre) {
            $correo = 'rec.tutor.'.strtolower($nombre).'@ejemplo.com';
            $this->enviar('post', '/tutores', [
                'nombre' => $nombre, 'apellido_paterno' => $c['token'], 'apellido_materno' => 'Prueba',
                'email' => $correo, 'curp' => self::curp($n++), 'telefono1' => '9610000002',
            ]);
            static::$e['tutor_'.$k.($i + 1)] = Tutor::where('email', $correo)->value('id_tutor');
        }
        foreach ($c['alumnos'] as $i => [$nombre]) {
            $curp = self::curp($n++, 'M');
            $this->enviar('post', '/alumnos', [
                'nombre' => $nombre, 'apellido_paterno' => $c['token'], 'apellido_materno' => 'Prueba',
                'curp' => $curp, 'fecha_nacimiento' => '2012-05-10', 'genero' => 'FEMENINO',
                'id_tutor' => static::$e['tutor_'.$k.($i + 1)], 'tipo_tutor' => 'FAMILIAR', 'parentesco_tutor' => 'MADRE',
                'tiene_enfermedad' => '0', 'tiene_alergia' => '0',
            ]);
            static::$e['alumno_'.$k.($i + 1)] = Alumno::where('curp', $curp)->value('id_alumno');
        }

        // Inscripciones y pagos.
        foreach ($c['alumnos'] as $i => [$nombre, $curso, $situacion, $costo, $pago]) {
            $idAlumno = static::$e['alumno_'.$k.($i + 1)];
            $idCurso = static::$e['curso_'.$k.($curso + 1)];
            $this->enviar('post', '/inscripciones', array_filter([
                'id_alumno' => $idAlumno, 'id_curso' => $idCurso, 'situacion_pago' => $situacion,
                'costo_acordado' => $costo,
            ], fn ($v) => $v !== null));
            $inscripcion = Inscripcion::where('id_alumno', $idAlumno)->where('id_curso', $idCurso)->firstOrFail();
            static::$e['insc_'.$k.($i + 1)] = $inscripcion->id_inscripcion;
            static::$e['folio_'.$k.($i + 1)] = $inscripcion->numero_folio;

            if ($pago !== null) {
                $this->enviar('post', '/pagos', [
                    'id_inscripcion' => $inscripcion->id_inscripcion, 'fecha_pago' => '2026-12-20',
                    'monto' => $pago, 'metodo_pago' => 'EFECTIVO',
                ]);
                static::$e['pago_'.$k.($i + 1)] = Pago::where('id_inscripcion', $inscripcion->id_inscripcion)->value('id_pago');
            }
        }

        // Asistencia del primer curso: la captura el director (de la hoja que
        // el maestro llena a mano).
        $this->enviar('post', '/asistencia', [
            'id_curso' => static::$e["curso_{$k}1"], 'fecha_clase' => $c['cursos'][0][1],
            'inscripciones' => [static::$e["insc_{$k}1"], static::$e["insc_{$k}2"]],
            'presentes' => [static::$e["insc_{$k}1"]],
        ]);

        // Reconocimiento del primer alumno.
        $this->comoWeb("director_{$k}");
        $this->enviar('post', '/constancias', ['id_inscripcion' => static::$e["insc_{$k}1"], 'fecha_emision' => '2027-06-30']);
        static::$e["constancia_{$k}"] = Constancia::where('id_inscripcion', static::$e["insc_{$k}1"])->value('id_constancia');
    }

    /** Envía un formulario y exige que se haya aceptado (redirección sin errores). */
    private function enviar(string $metodo, string $uri, array $datos): void
    {
        $r = $this->{$metodo}($uri, $datos);
        $errores = session('errors')?->all() ?? [];
        if (! $r->isRedirect() || $errores || session('error')) {
            throw new RuntimeException("El escenario no pudo hacer {$metodo} {$uri} (".$r->getStatusCode().'): '
                .implode(' | ', array_merge($errores, array_filter([session('error')]))));
        }
    }

    /** Vacía todas las tablas de conecuelta_pruebas (no las vistas ni migrations). */
    private function vaciarBase(): void
    {
        $tablas = collect(DB::select("SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'", [self::BASE_PRUEBAS]))
            ->pluck('t')->reject(fn ($t) => in_array($t, ['migrations', 'municipio'], true)); // el catálogo de municipios se conserva

        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tablas as $tabla) {
            DB::statement("TRUNCATE TABLE `{$tabla}`");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    }
}
