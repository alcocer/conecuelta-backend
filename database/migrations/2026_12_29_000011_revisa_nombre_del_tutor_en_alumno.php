<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * El nombre del tutor del alumno deja de capturarse como texto
 * (alumno.nombre_padre_madre_tutor): se toma de la tabla tutor, ligada por
 * alumno.id_tutor. El parentesco (alumno.parentesco_tutor) se queda.
 *
 * Antes de dejar de usar la columna, compara su texto con el nombre del
 * tutor ligado (sin importar mayúsculas, acentos ni espacios) y lista, en la
 * consola y en el log, los alumnos donde no coincide o que no tienen tutor
 * ligado, para revisarlos a mano.
 *
 * No cambia la estructura ni borra datos: la columna ya acepta vacíos y se
 * queda sin uso hasta que se confirme quitarla. Se puede correr varias veces.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('alumno') || ! Schema::hasColumn('alumno', 'nombre_padre_madre_tutor')) {
            return;
        }

        $this->reportar(self::revisar());
    }

    public function down(): void
    {
        // No cambió nada.
    }

    /**
     * Alumnos que hay que revisar: [id, alumno, texto, tutor] con tutor null
     * si no tiene tutor ligado. Los que no tienen texto y sí tienen tutor no
     * se listan (no hay nada que comparar).
     */
    public static function revisar(): array
    {
        $filas = DB::table('alumno')
            ->leftJoin('tutor', 'tutor.id_tutor', '=', 'alumno.id_tutor')
            ->orderBy('alumno.id_alumno')
            ->get([
                'alumno.id_alumno', 'alumno.nombre', 'alumno.apellido_paterno', 'alumno.nombre_padre_madre_tutor as texto',
                'tutor.id_tutor', 'tutor.nombre as tutor_nombre', 'tutor.apellido_paterno as tutor_paterno', 'tutor.apellido_materno as tutor_materno',
            ]);

        $revisar = [];
        foreach ($filas as $fila) {
            $tutor = $fila->id_tutor === null ? null : trim(preg_replace('/\s+/', ' ', implode(' ', [
                $fila->tutor_nombre, $fila->tutor_paterno, $fila->tutor_materno === 'SIN APELLIDO' ? '' : $fila->tutor_materno,
            ])));
            $texto = trim((string) $fila->texto);

            if ($tutor === null || ($texto !== '' && self::normalizar($texto) !== self::normalizar($tutor))) {
                $revisar[] = [
                    'id_alumno' => $fila->id_alumno,
                    'alumno' => trim("{$fila->nombre} {$fila->apellido_paterno}"),
                    'texto' => $texto,
                    'tutor' => $tutor,
                ];
            }
        }

        return $revisar;
    }

    /** Sin acentos, en minúsculas y con un solo espacio entre palabras. */
    public static function normalizar(string $nombre): string
    {
        return trim(preg_replace('/\s+/', ' ', strtolower(Str::ascii($nombre))));
    }

    private function reportar(array $revisar): void
    {
        if ($revisar === []) {
            return;
        }

        $lineas = array_map(fn ($r) => "  - alumno {$r['id_alumno']} «{$r['alumno']}»: texto \"{$r['texto']}\" / "
            .($r['tutor'] === null ? 'SIN TUTOR LIGADO' : "tutor ligado \"{$r['tutor']}\""), $revisar);
        $mensaje = 'Alumnos con nombre del padre, madre o tutor que no coincide con el tutor ligado, o sin tutor (revíselos a mano):'
            .PHP_EOL.implode(PHP_EOL, $lineas);

        Log::warning($mensaje);
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            echo PHP_EOL.$mensaje.PHP_EOL;
        }
    }
};
