<?php

namespace Tests\Feature\Recorrido;

/**
 * 2. Acceso por sección y por URL directa, para cada perfil, en web y API.
 *
 * Lo esperado sale de las reglas documentadas en routes/web.php, routes/api.php
 * y CLAUDE.md:
 * - ok: entra (200).
 * - bloq: 403 o 404.
 * - login: redirige a /login (web) o 401 (API).
 *
 * Maestros y alumnos no inician sesión: la columna "maestro_a" simula una
 * sesión o un token suyo que haya quedado de antes, y todo debe responder 403.
 * Pasar lista lo hacen el DIRECTOR (su casa) y el ADMINISTRADOR con el área
 * Asistencia.
 *
 * Cada celda se anota en sigrec-recorrido/matriz-*.jsonl para el reporte; la
 * prueba falla al final si alguna celda no coincide.
 */
class B01MatrizDeAccesoTest extends RecorridoTestCase
{
    private const ORDEN = ['general', 'admin_casas', 'admin_sin_pagos', 'director_a', 'director_b', 'maestro_a', 'visitante'];

    /** [sección => [url, esperado por perfil en el orden de ORDEN]] */
    private function seccionesWeb(): array
    {
        $e = static::$e;

        return [
            'Inicio (dashboard)' => ['/dashboard', 'ok ok ok ok ok bloq login'],
            'Casas de cultura' => ['/casas-cultura', 'ok ok ok ok ok bloq login'],
            'Directores' => ['/directores', 'ok bloq ok bloq bloq bloq login'],
            'Administradores' => ['/administradores', 'ok bloq bloq bloq bloq bloq login'],
            'Maestros' => ['/maestros', 'ok bloq ok ok ok bloq login'],
            'Cursos' => ['/cursos', 'ok bloq ok ok ok bloq login'],
            'Tutores' => ['/tutores', 'ok bloq ok ok ok bloq login'],
            'Alumnos' => ['/alumnos', 'ok bloq ok ok ok bloq login'],
            'Inscripciones' => ['/inscripciones', 'ok bloq ok ok ok bloq login'],
            'Pagos' => ['/pagos', 'ok bloq bloq ok ok bloq login'],
            'Asistencia' => ['/asistencia', 'ok bloq ok ok ok bloq login'],
            'Reconocimientos' => ['/constancias', 'ok bloq ok ok ok bloq login'],
            'Estadísticas' => ['/estadisticas', 'ok ok ok ok ok bloq login'],
            'Historial de cambios' => ['/modificaciones', 'ok bloq ok bloq bloq bloq login'],
            // URL directa a registros concretos.
            'URL: ficha de alumno de la Casa B' => ["/alumnos/{$e['alumno_b1']}", 'ok bloq ok bloq ok bloq login'],
            'URL: ficha de alumno de la Casa A de otro curso' => ["/alumnos/{$e['alumno_a3']}", 'ok bloq ok ok bloq bloq login'],
            'URL: ficha de tutor de la Casa B' => ["/tutores/{$e['tutor_b1']}", 'ok bloq ok bloq ok bloq login'],
            'URL: ficha de maestro de la Casa B' => ["/maestros/{$e['maestro_b1']}", 'ok bloq ok bloq ok bloq login'],
            'URL: ficha de curso de la Casa B' => ["/cursos/{$e['curso_b1']}", 'ok bloq ok bloq ok bloq login'],
            'URL: inscripción de la Casa A' => ["/inscripciones/{$e['insc_a1']}", 'ok bloq ok ok bloq bloq login'],
            'URL: comprobante PDF de la Casa A' => ["/inscripciones/{$e['insc_a1']}/comprobante", 'ok bloq ok ok bloq bloq login'],
            'URL: lista de asistencia PDF (curso A1)' => ["/asistencia/pdf?id_curso={$e['curso_a1']}", 'ok bloq ok ok bloq bloq login'],
            'URL: tomar asistencia (curso A1)' => ["/asistencia/tomar?id_curso={$e['curso_a1']}", 'ok bloq ok ok bloq bloq login'],
            'URL: reconocimiento de la Casa B' => ["/constancias/{$e['constancia_b']}", 'ok bloq ok bloq ok bloq login'],
            'URL: INE del maestro A1' => ["/maestros/{$e['maestro_a1']}/documentos/ine_documento", 'bloq bloq bloq ok bloq bloq login'],
            'URL: editar la Casa B' => ["/casas-cultura/{$e['casa_b']}/editar", 'ok ok ok bloq ok bloq login'],
            'URL: nuevo curso (solo director)' => ['/cursos-nuevo', 'bloq bloq bloq ok ok bloq login'],
            'URL: nuevo pago (solo director)' => ['/pagos-nuevo', 'bloq bloq bloq ok ok bloq login'],
        ];
    }

    private function seccionesApi(): array
    {
        $e = static::$e;

        return [
            'Casas de cultura' => ['/api/casas-cultura', 'ok ok ok ok ok bloq login'],
            'Directores' => ['/api/directores', 'ok bloq ok bloq bloq bloq login'],
            'Administradores' => ['/api/administradores', 'ok bloq bloq bloq bloq bloq login'],
            'Maestros' => ['/api/maestros', 'ok bloq ok ok ok bloq login'],
            'Cursos' => ['/api/cursos', 'ok bloq ok ok ok bloq login'],
            'Tutores' => ['/api/tutores', 'ok bloq ok ok ok bloq login'],
            'Alumnos' => ['/api/alumnos', 'ok bloq ok ok ok bloq login'],
            'Inscripciones' => ['/api/inscripciones', 'ok bloq ok ok ok bloq login'],
            'Pagos' => ['/api/pagos', 'ok bloq bloq ok ok bloq login'],
            'Asistencia' => ['/api/asistencias', 'ok bloq ok ok ok bloq login'],
            'Reconocimientos' => ['/api/constancias', 'ok bloq ok ok ok bloq login'],
            'Estadísticas (recaudación)' => ['/api/estadisticas/recaudacion-por-casa', 'ok ok ok ok ok bloq login'],
            'Estadísticas generales (solo admin)' => ['/api/estadisticas/generales', 'ok ok ok bloq bloq bloq login'],
            'URL: alumno de la Casa B' => ["/api/alumnos/{$e['alumno_b1']}", 'ok bloq ok bloq ok bloq login'],
            'URL: tutor de la Casa B' => ["/api/tutores/{$e['tutor_b1']}", 'ok bloq ok bloq ok bloq login'],
            'URL: curso de la Casa B' => ["/api/cursos/{$e['curso_b1']}", 'ok bloq ok bloq ok bloq login'],
            'URL: inscripción de la Casa B' => ["/api/inscripciones/{$e['insc_b1']}", 'ok bloq ok bloq ok bloq login'],
            'URL: pago de la Casa B' => ["/api/pagos/{$e['pago_b1']}", 'ok bloq bloq bloq ok bloq login'],
            'URL: reconocimiento de la Casa B' => ["/api/constancias/{$e['constancia_b']}", 'ok bloq ok bloq ok bloq login'],
            'URL: estadísticas de la Casa B' => ["/api/estadisticas/casas/{$e['casa_b']}", 'ok ok ok bloq ok bloq login'],
            'URL: INE del maestro B1' => ["/api/maestros/{$e['maestro_b1']}/documentos/ine_documento", 'bloq bloq bloq bloq ok bloq login'],
        ];
    }

    public function test_matriz_web(): void
    {
        $this->recorrer('web', $this->seccionesWeb());
    }

    public function test_matriz_api(): void
    {
        $this->recorrer('api', $this->seccionesApi());
    }

    private function recorrer(string $canal, array $secciones): void
    {
        $archivo = "matriz-{$canal}.jsonl";
        @unlink(sys_get_temp_dir().DIRECTORY_SEPARATOR.'sigrec-recorrido'.DIRECTORY_SEPARATOR.$archivo);
        $fallas = [];

        foreach ($secciones as $seccion => [$url, $esperados]) {
            $esperados = explode(' ', $esperados);
            foreach (self::ORDEN as $i => $perfil) {
                if ($canal === 'web') {
                    $this->comoWeb($perfil);
                    $r = $this->get($url);
                } else {
                    $this->comoApi($perfil);
                    $r = $this->getJson($url);
                }
                $real = $this->clasificar($r);
                $ok = $real === $esperados[$i];
                $this->anotar($archivo, ['seccion' => $seccion, 'url' => $url, 'perfil' => $perfil, 'esperado' => $esperados[$i], 'real' => $real, 'codigo' => $r->getStatusCode(), 'ok' => $ok]);
                if (! $ok) {
                    $fallas[] = "{$seccion} | {$perfil}: esperado {$esperados[$i]}, obtuvo {$real} ({$r->getStatusCode()}) en {$url}";
                }
            }
        }

        $this->assertSame([], $fallas, "Celdas de la matriz {$canal} que no coinciden:\n".implode("\n", $fallas));
    }
}
