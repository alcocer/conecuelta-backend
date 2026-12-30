<?php

namespace Tests\Feature\Recorrido;

use App\Models\Alumno;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * 2. Aislamiento entre casas: el director de una casa no puede ver, buscar,
 * editar, eliminar, descargar PDFs ni ver estadísticas de la otra (en ambos
 * sentidos), ni en listados, buscadores o selects de formularios.
 *
 * Cada revisión se anota en sigrec-recorrido/aislamiento.jsonl.
 */
class C01AislamientoEntreCasasTest extends RecorridoTestCase
{
    public static function sentidos(): array
    {
        return ['director A contra Casa B' => ['a', 'b'], 'director B contra Casa A' => ['b', 'a']];
    }

    private array $fallas = [];

    private function revisar(string $sentido, string $que, bool $ok, string $detalle = ''): void
    {
        $this->anotar('aislamiento.jsonl', ['sentido' => $sentido, 'revision' => $que, 'ok' => $ok, 'detalle' => $detalle]);
        if (! $ok) {
            $this->fallas[] = "{$que}".($detalle ? " ({$detalle})" : '');
        }
    }

    /** Foto de las tablas de la otra casa para comprobar que nada cambió. */
    private function fotoDeLaCasa(string $o): array
    {
        $e = static::$e;

        return [
            'casa' => (array) DB::table('casa_cultura')->where('id_casa_cultura', $e["casa_{$o}"])->first(),
            'cursos' => DB::table('curso')->whereIn('id_curso', [$e["curso_{$o}1"], $e["curso_{$o}2"]])->orderBy('id_curso')->get()->map(fn ($f) => (array) $f)->all(),
            'alumnos' => DB::table('alumno')->where('id_casa_cultura', $e["casa_{$o}"])->orderBy('id_alumno')->get()->map(fn ($f) => (array) $f)->all(),
            'tutores' => DB::table('tutor')->where('id_casa_cultura', $e["casa_{$o}"])->orderBy('id_tutor')->get()->map(fn ($f) => (array) $f)->all(),
            'maestros' => DB::table('maestro')->where('id_casa_cultura', $e["casa_{$o}"])->orderBy('id_maestro')->get()->map(fn ($f) => (array) $f)->all(),
            'inscripciones' => DB::table('inscripcion')->whereIn('id_curso', [$e["curso_{$o}1"], $e["curso_{$o}2"]])->orderBy('id_inscripcion')->get()->map(fn ($f) => (array) $f)->all(),
            'pagos' => DB::table('pago')->join('inscripcion', 'inscripcion.id_inscripcion', '=', 'pago.id_inscripcion')->whereIn('inscripcion.id_curso', [$e["curso_{$o}1"], $e["curso_{$o}2"]])->count(),
            'asistencias' => DB::table('asistencia')->join('inscripcion', 'inscripcion.id_inscripcion', '=', 'asistencia.id_inscripcion')->whereIn('inscripcion.id_curso', [$e["curso_{$o}1"], $e["curso_{$o}2"]])->count(),
            'constancias' => DB::table('constancia')->where('id_constancia', $e["constancia_{$o}"])->count(),
            'contrasena_maestro' => DB::table('usuario')->where('id_usuario', $e["maestro_{$o}1"])->value('contrasena'),
        ];
    }

    #[DataProvider('sentidos')]
    public function test_no_ve_ni_abre_por_url_lo_de_la_otra_casa(string $k, string $o): void
    {
        $e = static::$e;
        $sentido = "director {$k} → casa {$o}";
        $this->comoWeb("director_{$k}");

        $urls = [
            'editar la casa' => "/casas-cultura/{$e["casa_$o"]}/editar",
            'ficha de la casa' => "/casas-cultura/{$e["casa_$o"]}",
            'ficha de tutor' => "/tutores/{$e["tutor_{$o}1"]}",
            'editar tutor' => "/tutores/{$e["tutor_{$o}1"]}/edit",
            'ficha de alumno' => "/alumnos/{$e["alumno_{$o}1"]}",
            'editar alumno' => "/alumnos/{$e["alumno_{$o}1"]}/editar",
            'ficha de maestro' => "/maestros/{$e["maestro_{$o}1"]}",
            'editar maestro' => "/maestros/{$e["maestro_{$o}1"]}/editar",
            'documento INE del maestro' => "/maestros/{$e["maestro_{$o}1"]}/documentos/ine_documento",
            'comprobante de domicilio del maestro' => "/maestros/{$e["maestro_{$o}1"]}/documentos/comprobante_domicilio",
            'ficha de curso (precio)' => "/cursos/{$e["curso_{$o}1"]}",
            'editar curso' => "/cursos/{$e["curso_{$o}1"]}/editar",
            'ficha de inscripción' => "/inscripciones/{$e["insc_{$o}1"]}",
            'comprobante PDF' => "/inscripciones/{$e["insc_{$o}1"]}/comprobante",
            'asistencia del curso' => "/asistencia?id_curso={$e["curso_{$o}1"]}",
            'lista de asistencia PDF' => "/asistencia/pdf?id_curso={$e["curso_{$o}1"]}",
            'tomar asistencia' => "/asistencia/tomar?id_curso={$e["curso_{$o}1"]}",
            'reconocimiento' => "/constancias/{$e["constancia_$o"]}",
        ];
        foreach ($urls as $que => $url) {
            $codigo = $this->get($url)->getStatusCode();
            $this->revisar($sentido, "web GET {$que}", in_array($codigo, [403, 404], true), "{$url} → {$codigo}");
        }

        $api = [
            'casa' => "/api/casas-cultura/{$e["casa_$o"]}",
            'tutor' => "/api/tutores/{$e["tutor_{$o}1"]}",
            'alumno' => "/api/alumnos/{$e["alumno_{$o}1"]}",
            'maestro' => "/api/maestros/{$e["maestro_{$o}1"]}",
            'documento del maestro' => "/api/maestros/{$e["maestro_{$o}1"]}/documentos/ine_documento",
            'curso' => "/api/cursos/{$e["curso_{$o}1"]}",
            'inscripción' => "/api/inscripciones/{$e["insc_{$o}1"]}",
            'comprobante' => "/api/inscripciones/{$e["insc_{$o}1"]}/comprobante",
            'pago' => "/api/pagos/{$e["pago_{$o}1"]}",
            'reconocimiento' => "/api/constancias/{$e["constancia_$o"]}",
            'estadísticas de la casa' => "/api/estadisticas/casas/{$e["casa_$o"]}",
        ];
        $this->comoApi("director_{$k}");
        foreach ($api as $que => $url) {
            $codigo = $this->getJson($url)->getStatusCode();
            $this->revisar($sentido, "API GET {$que}", in_array($codigo, [403, 404], true), "{$url} → {$codigo}");
        }

        $this->assertSame([], $this->fallas, "Fugas entre casas ({$sentido}):\n".implode("\n", $this->fallas));
    }

    #[DataProvider('sentidos')]
    public function test_listados_buscadores_y_selects_no_muestran_la_otra_casa(string $k, string $o): void
    {
        $sentido = "director {$k} → casa {$o}";
        $token = self::CASAS[$o]['token'];
        $propio = self::CASAS[$k]['token'];
        $this->comoWeb("director_{$k}");

        $paginas = [
            'inicio' => '/dashboard',
            'listado de casas' => '/casas-cultura',
            'listado de tutores' => '/tutores',
            'listado de alumnos' => '/alumnos',
            'listado de maestros' => '/maestros',
            'listado de cursos' => '/cursos',
            'listado de inscripciones' => '/inscripciones',
            'listado de pagos' => '/pagos',
            'asistencia' => '/asistencia',
            'listado de reconocimientos' => '/constancias',
            'estadísticas' => '/estadisticas',
            'estadísticas filtrando la otra casa' => '/estadisticas?id_casa_cultura='.static::$e["casa_{$o}"],
            // Se busca por el nombre de un alumno de la otra casa: la página repite el
            // término en la caja de búsqueda, por eso se revisa el apellido distintivo.
            'buscador de alumnos (tutores)' => '/tutores/buscar-alumno?q='.self::CASAS[$o]['alumnos'][0][0],
            'buscador de alumnos por CURP ajeno' => '/tutores/buscar-alumno?q='.Alumno::whereKey(static::$e["alumno_{$o}1"])->value('curp'),
            'select de nueva inscripción' => '/inscripciones-nueva',
            'select de nuevo pago' => '/pagos-nuevo',
            'select de nuevo reconocimiento' => '/constancias-nueva',
            'select de nuevo curso (maestros)' => '/cursos-nuevo',
            'select de nuevo alumno (tutores)' => '/alumnos-nuevo',
            'select de nuevo maestro (casas)' => '/maestros-nuevo',
            'formulario de nuevo tutor' => '/tutores/create',
            'tomar asistencia (cursos)' => '/asistencia/tomar',
        ];
        foreach ($paginas as $que => $url) {
            $r = $this->get($url);
            $html = $r->getContent();
            $ok = $r->getStatusCode() === 200 && ! str_contains($html, $token);
            $this->revisar($sentido, "web {$que} sin datos de la otra casa", $ok, "{$url} → {$r->getStatusCode()}".(str_contains($html, $token) ? ", aparece «{$token}»" : ''));
        }
        // Control: el director sí ve lo suyo en su listado de alumnos.
        $this->revisar($sentido, 'control: ve a sus propios alumnos', str_contains($this->get('/alumnos')->getContent(), $propio));
        $this->revisar($sentido, 'control: el buscador encuentra a sus propios alumnos', str_contains($this->get('/tutores/buscar-alumno?q='.self::CASAS[$k]['alumnos'][0][0])->getContent(), $propio));

        $this->comoApi("director_{$k}");
        $api = [
            'casas' => '/api/casas-cultura', 'tutores' => '/api/tutores', 'alumnos' => '/api/alumnos',
            'maestros' => '/api/maestros', 'cursos (precios)' => '/api/cursos', 'inscripciones' => '/api/inscripciones',
            'pagos' => '/api/pagos', 'asistencias' => '/api/asistencias', 'reconocimientos' => '/api/constancias',
            'recaudación por casa' => '/api/estadisticas/recaudacion-por-casa',
            'recaudación por periodo' => '/api/estadisticas/recaudacion-por-casa-periodo',
            'alumnos activos por casa' => '/api/estadisticas/alumnos-activos-por-casa',
            'cursos por casa' => '/api/estadisticas/cursos-por-casa',
            'reconocimientos por casa' => '/api/estadisticas/constancias-por-casa',
            'maestros por casa' => '/api/estadisticas/maestros-por-casa',
            'recaudación por rango' => '/api/estadisticas/recaudacion-por-rango-fechas?fecha_inicio=2027-01-01&fecha_fin=2027-12-31',
            'recaudación mensual' => '/api/estadisticas/recaudacion-mensual?anio=2027',
            'top cursos' => '/api/estadisticas/top-cursos',
            'top cursos pidiendo la otra casa' => '/api/estadisticas/top-cursos?id_casa_cultura='.static::$e["casa_{$o}"],
            'asistencia por curso' => '/api/estadisticas/asistencia-por-curso',
            'asistencias filtrando inscripción ajena' => '/api/asistencias?id_inscripcion='.static::$e["insc_{$o}1"],
        ];
        foreach ($api as $que => $url) {
            $r = $this->getJson($url);
            $json = $r->getContent();
            $ids = [static::$e["curso_{$o}1"], static::$e["curso_{$o}2"]];
            $cursoAjeno = collect($r->json('data') ?? $r->json() ?? [])->contains(fn ($f) => is_array($f) && in_array($f['id_curso'] ?? null, $ids, true) && ! array_key_exists('id_inscripcion', $f));
            $ok = in_array($r->getStatusCode(), [200, 403], true) && ! str_contains($json, $token) && ! $cursoAjeno;
            $this->revisar($sentido, "API {$que} sin datos de la otra casa", $ok, "{$url} → {$r->getStatusCode()}".(str_contains($json, $token) ? ", aparece «{$token}»" : ''));
        }

        $this->assertSame([], $this->fallas, "Fugas entre casas ({$sentido}):\n".implode("\n", $this->fallas));
    }

    #[DataProvider('sentidos')]
    public function test_no_edita_elimina_ni_registra_en_la_otra_casa(string $k, string $o): void
    {
        $e = static::$e;
        $sentido = "director {$k} → casa {$o}";
        $antes = $this->fotoDeLaCasa($o);
        $this->comoWeb("director_{$k}");

        $acciones = [
            'cambiar precio del curso' => ['put', "/cursos/{$e["curso_{$o}1"]}", ['nombre_curso' => 'Cambiado', 'id_casa_cultura' => $e["casa_$o"], 'id_maestro' => $e["maestro_{$o}1"], 'periodo' => 'ENERO-JULIO', 'costo_inscripcion' => 1]],
            'eliminar curso' => ['delete', "/cursos/{$e["curso_{$o}2"]}", []],
            'editar alumno' => ['put', "/alumnos/{$e["alumno_{$o}1"]}", ['nombre' => 'Cambiado', 'apellido_paterno' => 'Cambiado', 'curp' => self::curp(28), 'id_tutor' => $e["tutor_{$o}1"]]],
            'eliminar alumno' => ['delete', "/alumnos/{$e["alumno_{$o}3"]}", []],
            'editar tutor' => ['put', "/tutores/{$e["tutor_{$o}1"]}", ['nombre' => 'Cambiado', 'apellido_paterno' => 'Cambiado', 'email' => 'cambiado@ejemplo.com']],
            'eliminar tutor' => ['delete', "/tutores/{$e["tutor_{$o}3"]}", []],
            'editar maestro' => ['post', "/maestros/{$e["maestro_{$o}1"]}", ['nombre' => 'Cambiado', 'apellido_paterno' => 'Cambiado', 'id_casa_cultura' => $e["casa_$o"], 'usuario_login' => 'cambiado']],
            'eliminar maestro' => ['delete', "/maestros/{$e["maestro_{$o}2"]}", []],
            'restablecer contraseña del maestro' => ['post', "/maestros/{$e["maestro_{$o}1"]}/restablecer-contrasena", ['contrasena' => 'Otra-Clave-2026', 'contrasena_confirmation' => 'Otra-Clave-2026']],
            'editar inscripción' => ['put', "/inscripciones/{$e["insc_{$o}2"]}", ['estado' => 'RETIRADA', 'situacion_pago' => 'BECADO']],
            'eliminar inscripción' => ['delete', "/inscripciones/{$e["insc_{$o}2"]}", []],
            'eliminar pago' => ['delete', "/pagos/{$e["pago_{$o}1"]}", []],
            'eliminar reconocimiento' => ['delete', "/constancias/{$e["constancia_$o"]}", []],
            'editar la casa' => ['put', "/casas-cultura/{$e["casa_$o"]}", ['nombre' => 'Casa cambiada']],
            'inscribir alumno ajeno en curso propio' => ['post', '/inscripciones', ['id_alumno' => $e["alumno_{$o}1"], 'id_curso' => $e["curso_{$k}2"], 'situacion_pago' => 'PAGO_COMPLETO']],
            'inscribir alumno propio en curso ajeno' => ['post', '/inscripciones', ['id_alumno' => $e["alumno_{$k}1"], 'id_curso' => $e["curso_{$o}2"], 'situacion_pago' => 'PAGO_COMPLETO']],
            'registrar pago de inscripción ajena' => ['post', '/pagos', ['id_inscripcion' => $e["insc_{$o}1"], 'fecha_pago' => '2026-12-01', 'monto' => 1, 'metodo_pago' => 'EFECTIVO']],
            'emitir reconocimiento ajeno' => ['post', '/constancias', ['id_inscripcion' => $e["insc_{$o}3"], 'fecha_emision' => '2027-06-30']],
            'tomar asistencia en curso ajeno' => ['post', '/asistencia', ['id_curso' => $e["curso_{$o}1"], 'fecha_clase' => '2027-02-02', 'inscripciones' => [$e["insc_{$o}1"]], 'presentes' => [$e["insc_{$o}1"]]]],
            'registrar maestro en la otra casa' => ['post', '/maestros', ['nombre' => 'Intruso', 'apellido_paterno' => 'Intruso', 'correo_electronico' => 'intruso@ejemplo.com', 'usuario_login' => 'rec_intruso', 'contrasena' => self::CONTRASENA, 'telefono' => '9610000003', 'id_casa_cultura' => $e["casa_$o"]]],
            'crear curso en la otra casa' => ['post', '/cursos', ['nombre_curso' => 'Intruso', 'id_casa_cultura' => $e["casa_$o"], 'id_maestro' => $e["maestro_{$o}1"], 'periodo' => 'ENERO-JULIO', 'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-06-30', 'dias' => ['MARTES'], 'hora_inicio' => '10:00', 'hora_fin' => '12:00']],
            'registrar alumno con tutor ajeno' => ['post', '/alumnos', ['nombre' => 'Intruso', 'apellido_paterno' => 'Intruso', 'curp' => self::curp(27), 'id_tutor' => $e["tutor_{$o}1"], 'fecha_nacimiento' => '2012-05-10', 'tiene_enfermedad' => '0', 'tiene_alergia' => '0']],
        ];
        foreach ($acciones as $que => [$metodo, $url, $datos]) {
            $r = $this->{$metodo}($url, $datos);
            $codigo = $r->getStatusCode();
            $rechazado = in_array($codigo, [403, 404], true) || ($r->isRedirect() && (session('errors')?->any() || session('error')));
            $this->revisar($sentido, "web {$que} rechazado", $rechazado, "{$metodo} {$url} → {$codigo}");
        }

        $this->comoApi("director_{$k}");
        $accionesApi = [
            'cambiar precio del curso' => ['putJson', "/api/cursos/{$e["curso_{$o}1"]}", ['costo_inscripcion' => 1]],
            'eliminar alumno' => ['deleteJson', "/api/alumnos/{$e["alumno_{$o}3"]}", []],
            'editar tutor' => ['putJson', "/api/tutores/{$e["tutor_{$o}1"]}", ['nombre' => 'Cambiado']],
            'eliminar maestro' => ['deleteJson', "/api/maestros/{$e["maestro_{$o}2"]}", []],
            'editar pago' => ['putJson', "/api/pagos/{$e["pago_{$o}1"]}", ['metodo_pago' => 'TRANSFERENCIA']],
            'eliminar reconocimiento' => ['deleteJson', "/api/constancias/{$e["constancia_$o"]}", []],
            'editar la casa' => ['putJson', "/api/casas-cultura/{$e["casa_$o"]}", ['nombre' => 'Casa cambiada']],
            'inscribir alumno ajeno' => ['postJson', '/api/inscripciones', ['id_alumno' => $e["alumno_{$o}1"], 'id_curso' => $e["curso_{$k}2"], 'situacion_pago' => 'PAGO_COMPLETO']],
            'asistencia en inscripción ajena' => ['postJson', '/api/asistencias', ['id_inscripcion' => $e["insc_{$o}1"], 'fecha_clase' => '2027-02-03', 'presente' => true]],
            'asistencia masiva ajena' => ['postJson', '/api/asistencias/masiva', ['fecha_clase' => '2027-02-04', 'asistencias' => [['id_inscripcion' => $e["insc_{$o}1"], 'presente' => true]]]],
        ];
        foreach ($accionesApi as $que => [$metodo, $url, $datos]) {
            $codigo = $this->{$metodo}($url, $datos)->getStatusCode();
            $this->revisar($sentido, "API {$que} rechazado", in_array($codigo, [403, 404, 422], true), "{$url} → {$codigo}");
        }

        $despues = $this->fotoDeLaCasa($o);
        foreach ($antes as $parte => $valor) {
            $this->revisar($sentido, "los datos de la otra casa no cambiaron: {$parte}", $valor == $despues[$parte]);
        }

        $this->assertSame([], $this->fallas, "Acciones sobre la otra casa no rechazadas ({$sentido}):\n".implode("\n", $this->fallas));
    }
}
