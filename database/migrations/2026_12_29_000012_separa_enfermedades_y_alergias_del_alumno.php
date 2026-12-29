<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Separa enfermedades y alergias del alumno, que estaban mezcladas en
 * padece_enfermedad + descripcion_enfermedad_alergia:
 *
 * - tiene_enfermedad (BOOLEAN NULL) y enfermedades (VARCHAR 255 NULL)
 * - tiene_alergia (BOOLEAN NULL) y alergias (VARCHAR 255 NULL)
 *
 * NULL en tiene_* significa "no se ha preguntado" (distinto de No).
 * Copia tiene_enfermedad = padece_enfermedad y el texto viejo a enfermedades
 * cuando padece_enfermedad es verdadero; las alergias quedan sin registrar.
 * Lista en la consola y en el log los alumnos cuyo texto viejo menciona
 * alergias, para separarlos a mano.
 *
 * Las columnas viejas se conservan sin uso hasta que se confirme quitarlas.
 * Se puede correr varias veces (solo copia a los que no tienen respuesta).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('alumno')) {
            return;
        }

        $despues = Schema::hasColumn('alumno', 'descripcion_enfermedad_alergia') ? 'descripcion_enfermedad_alergia' : null;
        foreach ([
            'tiene_enfermedad' => fn (Blueprint $t) => $t->boolean('tiene_enfermedad')->nullable()->comment('NULL: no se ha preguntado'),
            'enfermedades' => fn (Blueprint $t) => $t->string('enfermedades', 255)->nullable(),
            'tiene_alergia' => fn (Blueprint $t) => $t->boolean('tiene_alergia')->nullable()->comment('NULL: no se ha preguntado'),
            'alergias' => fn (Blueprint $t) => $t->string('alergias', 255)->nullable(),
        ] as $columna => $definir) {
            if (! Schema::hasColumn('alumno', $columna)) {
                Schema::table('alumno', function (Blueprint $t) use ($definir, $despues) {
                    $c = $definir($t);
                    if ($despues) {
                        $c->after($despues);
                    }
                });
            }
            $despues = $columna;
        }

        if (! Schema::hasColumn('alumno', 'padece_enfermedad') || ! Schema::hasColumn('alumno', 'descripcion_enfermedad_alergia')) {
            return;
        }

        // Enfermedad: la respuesta vieja y, si era Sí, su texto.
        DB::table('alumno')->whereNull('tiene_enfermedad')->whereNotNull('padece_enfermedad')->update([
            'tiene_enfermedad' => DB::raw('padece_enfermedad'),
            'enfermedades' => DB::raw("CASE WHEN padece_enfermedad = 1 AND TRIM(COALESCE(descripcion_enfermedad_alergia, '')) <> '' THEN TRIM(descripcion_enfermedad_alergia) ELSE NULL END"),
        ]);

        $this->reportar(self::mencionanAlergias());
    }

    public function down(): void
    {
        foreach (['tiene_enfermedad', 'enfermedades', 'tiene_alergia', 'alergias'] as $columna) {
            if (Schema::hasTable('alumno') && Schema::hasColumn('alumno', $columna)) {
                Schema::table('alumno', fn (Blueprint $t) => $t->dropColumn($columna));
            }
        }
    }

    /** Alumnos cuyo texto viejo menciona alergias ("alerg", sin importar acentos ni mayúsculas). */
    public static function mencionanAlergias(): array
    {
        return DB::table('alumno')
            ->whereNotNull('descripcion_enfermedad_alergia')
            ->orderBy('id_alumno')
            ->get(['id_alumno', 'nombre', 'apellido_paterno', 'descripcion_enfermedad_alergia'])
            ->filter(fn ($a) => str_contains(strtolower(Str::ascii($a->descripcion_enfermedad_alergia)), 'alerg'))
            ->values()
            ->all();
    }

    private function reportar(array $alumnos): void
    {
        if ($alumnos === []) {
            return;
        }

        $lineas = array_map(fn ($a) => "  - alumno {$a->id_alumno} «{$a->nombre} {$a->apellido_paterno}»: \"{$a->descripcion_enfermedad_alergia}\"", $alumnos);
        $mensaje = 'Alumnos cuyo texto de enfermedad menciona alergias (sepárelos a mano en el formulario del alumno):'
            .PHP_EOL.implode(PHP_EOL, $lineas);

        Log::warning($mensaje);
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            echo PHP_EOL.$mensaje.PHP_EOL;
        }
    }
};
