<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Días de clase del curso como tabla (curso_dia: un renglón por día, de
 * LUNES a DOMINGO) en lugar del texto libre curso.dias_clase, para poder
 * revisar los choques de horario de los maestros.
 *
 * Convierte los textos existentes sin importar acentos ni mayúsculas
 * ("Lunes, Miércoles y Viernes", "lunes a viernes", "Mar-Jue", "sábados"...).
 * Los que no puede interpretar completos no se convierten: los lista en la
 * consola y en el log para capturarlos a mano. La columna dias_clase se
 * conserva, sin uso, como respaldo del texto original.
 *
 * No borra datos y se puede correr varias veces (no toca los cursos que ya
 * tienen días en curso_dia).
 */
return new class extends Migration
{
    private const DIAS = ['LUNES', 'MARTES', 'MIERCOLES', 'JUEVES', 'VIERNES', 'SABADO', 'DOMINGO'];

    /** Palabras y abreviaturas de cada día, ya sin acentos y en minúsculas. */
    private const PALABRAS = [
        'lunes' => 'LUNES', 'lun' => 'LUNES',
        'martes' => 'MARTES', 'mar' => 'MARTES',
        'miercoles' => 'MIERCOLES', 'mie' => 'MIERCOLES', 'mier' => 'MIERCOLES', 'mierc' => 'MIERCOLES',
        'jueves' => 'JUEVES', 'jue' => 'JUEVES', 'jues' => 'JUEVES',
        'viernes' => 'VIERNES', 'vie' => 'VIERNES', 'vier' => 'VIERNES',
        'sabado' => 'SABADO', 'sabados' => 'SABADO', 'sab' => 'SABADO',
        'domingo' => 'DOMINGO', 'domingos' => 'DOMINGO', 'dom' => 'DOMINGO',
    ];

    /** Palabras que solo unen días ("lunes y miércoles", "los días martes"). */
    private const UNIONES = ['y', 'e', 'de', 'los', 'las', 'dia', 'dias'];

    /** Palabras que indican un rango ("lunes a viernes"). */
    private const RANGO = ['a', 'al', 'hasta'];

    public function up(): void
    {
        if (! Schema::hasTable('curso')) {
            return;
        }

        if (! Schema::hasTable('curso_dia')) {
            Schema::create('curso_dia', function (Blueprint $t) {
                $t->unsignedInteger('id_curso');
                $t->enum('dia', self::DIAS);
                $t->primary(['id_curso', 'dia']);
                $t->foreign('id_curso', 'fk_curso_dia_curso')->references('id_curso')->on('curso')
                    ->cascadeOnDelete()->cascadeOnUpdate();
            });
        }

        if (! Schema::hasColumn('curso', 'dias_clase')) {
            return;
        }

        $sinConvertir = [];
        $cursos = DB::table('curso')
            ->whereNotNull('dias_clase')->where('dias_clase', '!=', '')
            ->whereNotExists(fn ($q) => $q->from('curso_dia')->whereColumn('curso_dia.id_curso', 'curso.id_curso'))
            ->orderBy('id_curso')->get(['id_curso', 'nombre_curso', 'dias_clase']);

        foreach ($cursos as $curso) {
            $dias = self::convertir($curso->dias_clase);
            if ($dias === null) {
                $sinConvertir[] = $curso;

                continue;
            }
            DB::table('curso_dia')->insert(array_map(fn ($dia) => ['id_curso' => $curso->id_curso, 'dia' => $dia], $dias));
        }

        $this->reportar($sinConvertir);
    }

    public function down(): void
    {
        Schema::dropIfExists('curso_dia');
    }

    /**
     * Convierte el texto a la lista de días en orden (LUNES...DOMINGO), o null
     * si tiene algo que no se reconoce o no trae ningún día.
     */
    public static function convertir(string $texto): ?array
    {
        $palabras = preg_split('/[^a-z]+/', strtolower(Str::ascii($texto)), -1, PREG_SPLIT_NO_EMPTY);
        $orden = array_flip(self::DIAS);
        $dias = [];
        $anterior = null;
        $enRango = false;

        foreach ($palabras as $palabra) {
            if (isset(self::PALABRAS[$palabra])) {
                $dia = self::PALABRAS[$palabra];
                if ($enRango) {
                    if ($orden[$dia] < $orden[$anterior]) {
                        return null;
                    }
                    for ($i = $orden[$anterior]; $i <= $orden[$dia]; $i++) {
                        $dias[] = self::DIAS[$i];
                    }
                    $enRango = false;
                } else {
                    $dias[] = $dia;
                }
                $anterior = $dia;
            } elseif (in_array($palabra, self::RANGO, true) && $anterior !== null && ! $enRango) {
                $enRango = true;
            } elseif (! in_array($palabra, self::UNIONES, true)) {
                return null;
            }
        }

        if ($enRango || $dias === []) {
            return null;
        }

        return array_values(array_filter(self::DIAS, fn ($dia) => in_array($dia, $dias, true)));
    }

    /** Lista en la consola y en el log los cursos que hay que capturar a mano. */
    private function reportar(array $sinConvertir): void
    {
        if ($sinConvertir === []) {
            return;
        }

        $lineas = array_map(fn ($c) => "  - curso {$c->id_curso} «{$c->nombre_curso}»: \"{$c->dias_clase}\"", $sinConvertir);
        $mensaje = 'Días de clase que no se pudieron convertir (captúrelos en el formulario del curso):'.PHP_EOL.implode(PHP_EOL, $lineas);

        Log::warning($mensaje);
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            echo PHP_EOL.$mensaje.PHP_EOL;
        }
    }
};
