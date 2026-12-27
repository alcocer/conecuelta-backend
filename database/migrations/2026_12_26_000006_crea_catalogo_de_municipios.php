<?php

use App\Services\CatalogoMunicipiosService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de municipios de Chiapas (claves INEGI).
 *
 * - Crea la tabla municipio (cve_mun CHAR(3), nombre) y la llena con
 *   database/data/municipios-chiapas.txt sin duplicar las que ya tenga.
 * - Agrega cve_mun (con su llave foránea) a usuario, tutor y casa_cultura.
 * - Llena cve_mun comparando el municipio escrito a mano con el catálogo, sin
 *   importar acentos, mayúsculas ni espacios de más ("tuxtla gutierrez" → 101).
 *   La columna de texto "municipio" se conserva tal cual.
 *
 * Se puede correr varias veces: solo agrega lo que falta y solo llena las
 * claves vacías. Al final escribe los registros que no coincidieron.
 */
return new class extends Migration
{
    /** Tablas que guardan el municipio y la columna de su llave primaria. */
    private const TABLAS = [
        'usuario' => 'id_usuario',
        'tutor' => 'id_tutor',
        'casa_cultura' => 'id_casa_cultura',
    ];

    /** Registros cuyo municipio no coincidió con el catálogo (para revisarlos). */
    public array $sinCoincidencia = [];

    public function up(): void
    {
        $esMysql = in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);

        if (! Schema::hasTable('municipio')) {
            Schema::create('municipio', function (Blueprint $t) use ($esMysql) {
                if ($esMysql) {
                    $t->charset = 'utf8mb4';
                    $t->collation = 'utf8mb4_spanish_ci';
                }
                $t->char('cve_mun', 3)->primary()->comment('clave INEGI del municipio');
                $t->string('nombre', 100);
            });
        }
        DB::table('municipio')->insertOrIgnore(CatalogoMunicipiosService::filas());

        $indice = CatalogoMunicipiosService::indicePorNombre();
        $this->sinCoincidencia = [];

        foreach (self::TABLAS as $tabla => $llave) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }

            if (! Schema::hasColumn($tabla, 'cve_mun')) {
                Schema::table($tabla, function (Blueprint $t) use ($tabla, $esMysql) {
                    $columna = $t->char('cve_mun', 3)->nullable()->comment('municipio del catálogo (tabla municipio)');
                    if ($esMysql) {
                        $columna->collation('utf8mb4_spanish_ci');
                    }
                    if (Schema::hasColumn($tabla, 'municipio')) {
                        $columna->after('municipio');
                    }
                    $t->foreign('cve_mun', "fk_{$tabla}_municipio")
                        ->references('cve_mun')->on('municipio')
                        ->restrictOnDelete()->cascadeOnUpdate();
                });
            }

            if (Schema::hasColumn($tabla, 'municipio')) {
                $this->llenarClaves($tabla, $llave, $indice);
            }
        }

        $this->informar();
    }

    /**
     * Quita cve_mun de las tablas y borra el catálogo. El texto "municipio"
     * sigue en su columna.
     */
    public function down(): void
    {
        foreach (self::TABLAS as $tabla => $llave) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'cve_mun')) {
                Schema::table($tabla, function (Blueprint $t) use ($tabla) {
                    $t->dropForeign("fk_{$tabla}_municipio");
                    $t->dropColumn('cve_mun');
                });
            }
        }
        Schema::dropIfExists('municipio');
    }

    /**
     * Pone la clave del catálogo en los registros con municipio escrito y
     * cve_mun vacío; los que no coinciden se anotan en $sinCoincidencia.
     */
    private function llenarClaves(string $tabla, string $llave, array $indice): void
    {
        DB::table($tabla)
            ->whereNull('cve_mun')
            ->whereNotNull('municipio')
            ->where('municipio', '!=', '')
            ->orderBy($llave)
            ->get([$llave, 'municipio'])
            ->each(function ($fila) use ($tabla, $llave, $indice) {
                $clave = CatalogoMunicipiosService::claveDe($fila->municipio, $indice);
                if ($clave === null) {
                    if (trim($fila->municipio) !== '') {
                        $this->sinCoincidencia[] = ['tabla' => $tabla, 'id' => $fila->{$llave}, 'municipio' => $fila->municipio];
                    }

                    return;
                }
                DB::table($tabla)->where($llave, $fila->{$llave})->update(['cve_mun' => $clave]);
            });
    }

    /**
     * Escribe en la consola (y en el log) los registros sin coincidencia.
     */
    private function informar(): void
    {
        if ($this->sinCoincidencia === []) {
            return;
        }

        $lineas = array_map(fn ($r) => "  {$r['tabla']} #{$r['id']}: \"{$r['municipio']}\"", $this->sinCoincidencia);
        $mensaje = 'Municipios sin coincidencia en el catálogo ('.count($lineas)."); quedaron con cve_mun vacío:\n".implode("\n", $lineas);

        if (app()->runningUnitTests()) {
            return;
        }
        logger()->warning($mensaje);
        if (app()->runningInConsole()) {
            fwrite(STDOUT, $mensaje."\n");
        }
    }
};
